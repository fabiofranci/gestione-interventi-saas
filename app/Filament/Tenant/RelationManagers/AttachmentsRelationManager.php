<?php

namespace App\Filament\Tenant\RelationManagers;

use App\Models\Attachment;
use App\Models\TenantUser;
use App\Services\AttachmentService;
use App\Services\AttachmentStorageService;
use App\Support\AttachmentCategories;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

abstract class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    abstract protected function categories(): array;

    protected function supportsOperationalFlag(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withTrashed())
            ->columns([
                TextColumn::make('mime_type')->label('Tipo')->formatStateUsing(fn (?string $state): string => match (true) {
                    str_starts_with((string) $state, 'image/') => '🖼️ Immagine',
                    str_starts_with((string) $state, 'video/') => '🎬 Video',
                    $state === 'application/pdf' => '📄 PDF',
                    default => '📎 Documento',
                }),
                TextColumn::make('title')->label('Titolo')->searchable(),
                TextColumn::make('category')->label('Categoria')->badge()->formatStateUsing(fn (string $state): string => AttachmentCategories::label($state)),
                TextColumn::make('original_name')->label('File')->limit(35),
                TextColumn::make('size_bytes')->label('Dimensione')->formatStateUsing(fn (int $state): string => Number::fileSize($state)),
                TextColumn::make('document_date')->label('Data documento')->date('d/m/Y'),
                TextColumn::make('expires_at')->label('Scadenza')->date('d/m/Y')->badge()->color(fn (Attachment $record): string => $this->expiryColor($record))->formatStateUsing(fn ($state, Attachment $record): string => $this->expiryLabel($record)),
                TextColumn::make('uploadedBy.name')->label('Caricato da')->placeholder('Sistema'),
                TextColumn::make('created_at')->label('Caricato il')->dateTime('d/m/Y H:i'),
            ])
            ->filters([
                TrashedFilter::make()->label('Eliminati'),
                SelectFilter::make('category')->label('Categoria')->options($this->categories()),
                TernaryFilter::make('is_confidential')->label('Riservato'),
                TernaryFilter::make('expired')->label('Scadenza')->queries(
                    true: fn (Builder $query): Builder => $query->whereDate('expires_at', '<', today()),
                    false: fn (Builder $query): Builder => $query->whereBetween('expires_at', [today(), today()->addDays(30)]),
                )->trueLabel('Scaduti')->falseLabel('In scadenza entro 30 giorni'),
            ])
            ->headerActions([
                Action::make('upload')->label('Carica allegato')->schema($this->uploadSchema())->action(function (array $data): void {
                    $file = $data['file'];
                    unset($data['file']);
                    app(AttachmentService::class)->upload($this->getOwnerRecord(), $file, $data, $this->actor(), request());
                    Notification::make()->title('Allegato caricato')->success()->send();
                }),
            ])
            ->recordActions([
                Action::make('preview')->label('Visualizza')->visible(fn (Attachment $record): bool => app(AttachmentService::class)->canPreview($record) && ! $record->trashed())->url(fn (Attachment $record): string => route('attachments.preview', ['attachment' => $record]))->openUrlInNewTab(),
                Action::make('download')->label('Scarica')->visible(fn (Attachment $record): bool => ! $record->trashed())->url(fn (Attachment $record): string => route('attachments.download', ['attachment' => $record])),
                Action::make('metadata')->label('Modifica metadati')->visible(fn (Attachment $record): bool => ! $record->trashed())->fillForm(fn (Attachment $record): array => $record->only(['category', 'title', 'description', 'document_date', 'expires_at', 'is_confidential', 'is_operational']))->schema($this->metadataSchema())->action(fn (Attachment $record, array $data) => app(AttachmentService::class)->updateMetadata($record, $data, $this->actor(), request())),
                Action::make('replace')->label('Sostituisci file')->visible(fn (Attachment $record): bool => ! $record->trashed())->requiresConfirmation()->schema([FileUpload::make('file')->label('Nuovo file')->required()->storeFiles(false)->acceptedFileTypes(array_keys(AttachmentStorageService::MIME_EXTENSIONS))->maxSize(153600)])->action(fn (Attachment $record, array $data) => app(AttachmentService::class)->replace($record, $data['file'], $this->actor(), request())),
                Action::make('delete')->label('Elimina')->color('danger')->visible(fn (Attachment $record): bool => ! $record->trashed())->requiresConfirmation()->action(fn (Attachment $record) => app(AttachmentService::class)->delete($record, $this->actor(), request())),
                Action::make('restore')->label('Ripristina')->color('success')->visible(fn (Attachment $record): bool => $record->trashed())->requiresConfirmation()->action(fn (Attachment $record) => app(AttachmentService::class)->restore($record, $this->actor(), request())),
                Action::make('force_delete')->label('Elimina definitivamente')->color('danger')->visible(fn (Attachment $record): bool => $record->trashed() && $this->actor()?->is_admin)->requiresConfirmation()->modalDescription('Il file e il record saranno eliminati definitivamente. Questa operazione non può essere annullata.')->action(fn (Attachment $record) => app(AttachmentService::class)->forceDelete($record, $this->actor(), request())),
            ]);
    }

    protected function uploadSchema(): array
    {
        return [
            Select::make('category')->label('Categoria')->options($this->categories())->required(),
            TextInput::make('title')->label('Titolo')->required()->maxLength(255),
            FileUpload::make('file')->label('File')->required()->storeFiles(false)->acceptedFileTypes(array_keys(AttachmentStorageService::MIME_EXTENSIONS))->maxSize(153600),
            DatePicker::make('document_date')->label('Data documento'),
            DatePicker::make('expires_at')->label('Scadenza'),
            Textarea::make('description')->label('Note'),
            Toggle::make('is_confidential')->label('Riservato'),
            Toggle::make('is_operational')->label('Disponibile agli operatori')->visible($this->supportsOperationalFlag()),
        ];
    }

    protected function metadataSchema(): array
    {
        $schema = $this->uploadSchema();

        return array_values(array_filter($schema, fn ($component): bool => ! $component instanceof FileUpload));
    }

    private function actor(): ?TenantUser
    {
        $user = auth('tenant_web')->user();

        return $user instanceof TenantUser ? $user : null;
    }

    private function expiryColor(Attachment $attachment): string
    {
        return match (true) {
            $attachment->expires_at === null => 'gray',
            $attachment->expires_at->isBefore(today()) => 'danger',
            $attachment->expires_at->lte(today()->addDays(30)) => 'warning',
            default => 'success',
        };
    }

    private function expiryLabel(Attachment $attachment): string
    {
        return match (true) {
            $attachment->expires_at === null => 'Nessuna scadenza',
            $attachment->expires_at->isBefore(today()) => 'Scaduto · '.$attachment->expires_at->format('d/m/Y'),
            $attachment->expires_at->lte(today()->addDays(30)) => 'In scadenza · '.$attachment->expires_at->format('d/m/Y'),
            default => 'Valido · '.$attachment->expires_at->format('d/m/Y'),
        };
    }
}

<?php

namespace App\Filament\Tenant\Resources\TenantUsers\Pages;

use App\Filament\Tenant\Resources\TenantUsers\TenantUserResource;
use App\Services\TenantUserAccessService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;

class ListTenantUsers extends ListRecords
{
    protected static string $resource = TenantUserResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nuovo utente'), Action::make('operator_access')->label('Crea operatore e accesso')->schema([TextInput::make('name')->label('Nome operatore')->required(), TextInput::make('email')->email()->required(), TextInput::make('phone')->label('Telefono'), TextInput::make('password')->password()->confirmed()->required()->minLength(8), TextInput::make('password_confirmation')->password()->required()])->action(fn (array $data) => app(TenantUserAccessService::class)->createOperatorAndAccess(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'active' => true], ['phone' => $data['phone'] ?? null]))];
    }
}

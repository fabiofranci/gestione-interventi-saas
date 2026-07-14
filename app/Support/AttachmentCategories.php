<?php

namespace App\Support;

final class AttachmentCategories
{
    public const SITE = [
        'sopralluogo' => 'Sopralluogo',
        'preventivo' => 'Preventivo',
        'foto' => 'Foto',
        'video' => 'Video',
        'planimetria' => 'Planimetria',
        'documento_tecnico' => 'Documento tecnico',
        'istruzioni_accesso' => 'Istruzioni di accesso',
        'sicurezza' => 'Sicurezza',
        'altro' => 'Altro',
    ];

    public const OPERATOR = [
        'contratto' => 'Contratto',
        'proroga' => 'Proroga',
        'cedolino' => 'Cedolino',
        'documento_identita' => 'Documento di identità',
        'attestato' => 'Attestato',
        'formazione_sicurezza' => 'Formazione sicurezza',
        'idoneita_sanitaria' => 'Idoneità sanitaria',
        'patentino' => 'Patentino',
        'altro' => 'Altro',
    ];

    public const CONFIDENTIAL_OPERATOR = ['contratto', 'cedolino', 'documento_identita', 'idoneita_sanitaria'];

    public static function label(string $category): string
    {
        return self::SITE[$category] ?? self::OPERATOR[$category] ?? $category;
    }
}

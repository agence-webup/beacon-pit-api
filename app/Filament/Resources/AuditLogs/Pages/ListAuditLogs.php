<?php

namespace App\Filament\Resources\AuditLogs\Pages;

use App\Filament\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    public function getSubheading(): ?string
    {
        return __('Qui a fait quoi dans l’administration : comptes, émetteurs, panneaux, clés, configuration, connexions. Les valeurs secrètes ne sont jamais enregistrées. Lecture seule.');
    }
}

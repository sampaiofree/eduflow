<?php

namespace App\Filament\Resources\IssuedCertificates\Pages;

use App\Filament\Resources\IssuedCertificates\IssuedCertificateResource;
use Filament\Resources\Pages\ListRecords;

class ListIssuedCertificates extends ListRecords
{
    protected static string $resource = IssuedCertificateResource::class;
}

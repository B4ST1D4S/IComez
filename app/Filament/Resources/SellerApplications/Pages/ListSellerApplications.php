<?php

namespace App\Filament\Resources\SellerApplications\Pages;

use App\Filament\Resources\SellerApplications\SellerApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListSellerApplications extends ListRecords
{
    protected static string $resource = SellerApplicationResource::class;

    protected ?string $subheading = 'Personas que pidieron vender con IComez desde la tienda («Quiero vender»).';
}

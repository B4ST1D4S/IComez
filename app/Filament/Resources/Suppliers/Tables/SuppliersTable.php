<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Enums\PaymentTerms;
use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('primaryContact')->withCount('offers'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable()->sortable()->fontFamily('mono')->size('sm'),
                TextColumn::make('name')->label('Proveedor')->searchable()->sortable()->weight('medium')
                    ->description(fn ($record) => $record->legal_name),
                TextColumn::make('primaryContact.name')->label('Contacto')
                    ->description(fn (Supplier $record) => $record->primaryContact === null ? null : ($record->primaryContact->whatsapp ?? $record->primaryContact->phone)),
                TextColumn::make('city')->label('Ciudad')->searchable()->toggleable(),
                TextColumn::make('payment_terms')->label('Pago')->badge()->toggleable(),
                TextColumn::make('offers_count')->label('Ofertas')->numeric()->sortable()->alignEnd(),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(SupplierStatus::class),
                SelectFilter::make('payment_terms')->label('Forma de pago')->options(PaymentTerms::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Aún no hay proveedores')
            ->emptyStateDescription('Registra tu primer proveedor para empezar a cargar productos.');
    }
}

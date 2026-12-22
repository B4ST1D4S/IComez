<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Enums\PaymentTerms;
use App\Enums\SupplierStatus;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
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
                // Prioridad editable en la fila: desempata a igual costo entre proveedores del mismo producto (D-35).
                TextInputColumn::make('priority')->label('Prioridad')->type('number')->placeholder('—')->width('6rem')
                    ->rules(['nullable', 'integer', 'min:1', 'max:999'])
                    ->disabled(fn () => ! (auth()->user()?->can('suppliers.update') ?? false))
                    ->tooltip('Desempata cuando varios proveedores tienen el mismo costo: 1 primero. Siempre gana el más barato con existencias.')
                    ->updateStateUsing(function (Supplier $record, mixed $state): ?int {
                        abort_unless(auth()->user()?->can('suppliers.update') ?? false, 403);
                        $record->update(['priority' => filled($state) ? (int) $state : null]);

                        return $record->priority;
                    })
                    ->sortable(),
                TextColumn::make('offers_count')->label('Ofertas')->numeric()->sortable()->alignEnd(),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(SupplierStatus::class),
                SelectFilter::make('payment_terms')->label('Forma de pago')->options(PaymentTerms::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('responses')->label('Lo que registró')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                    ->iconButton()->tooltip('Ver lo que registró en su enlace de precios (y lo que dejó sin costo)')
                    ->visible(fn () => auth()->user()?->can('offers.view_costs') ?? false)
                    ->url(fn (Supplier $record) => SupplierResource::getUrl('responses', ['record' => $record])),
                EditAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Aún no hay proveedores')
            ->emptyStateDescription('Registra tu primer proveedor para empezar a cargar productos.');
    }
}

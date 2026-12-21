<?php

namespace App\Filament\Pages;

use App\Enums\CommissionBasis;
use App\Enums\PriceRounding;
use App\Filament\Support\Fields;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use App\Support\PaymentOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Configuración comercial de la organización (ADR-005): IVA, redondeo, pasarela,
 * empaque, disponibilidad y datos de contacto de la tienda.
 *
 * @property-read Schema $form
 */
class CommercialSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static ?string $navigationLabel = 'Configuración comercial';

    protected static ?string $title = 'Configuración comercial';

    protected static ?string $slug = 'configuracion-comercial';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $organization = $this->organization();

        $this->form->fill([
            ...$organization->attributesToArray(),
            'payment_options' => PaymentOptions::normalize((array) ($organization->payment_options ?? [])),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->model($this->organization())
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                // Lado a lado (D-50): «Precios» ya no queda sola con media pantalla vacía.
                Section::make('Impuestos')
                    ->description('Confírmalo con tu contador (D-05/D-06). Sin este dato no se calculan precios.')
                    ->schema([
                        ToggleButtons::make('is_vat_responsible')->label('¿IComez es responsable de IVA?')
                            ->boolean('Sí, cobra y descuenta IVA', 'No es responsable de IVA')
                            ->inline()
                            ->required()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Si es responsable, el IVA que cobra el proveedor se descuenta y se suma el IVA de venta. Si no, el IVA del proveedor es parte del costo.'),
                    ]),

                Section::make('Precios')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        Select::make('price_rounding')->label('Redondeo del precio al público')
                            ->options(PriceRounding::class)->required()->native(false)
                            ->helperText('Siempre redondea hacia arriba para no perder margen.'),
                        Fields::money('packaging_cost', 'Empaque por unidad')->required(),
                        Fields::percent('other_cost_percent', 'Otros costos sobre la venta')->required(),
                    ]),

                Section::make('Medios de pago en la tienda')
                    ->description('Qué opciones ve el cliente al pedir. «Pronto» las anuncia sin dejarlas elegir; se activan cuando estén integradas. Siempre debe quedar al menos un medio activo.')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                    ->schema([
                        ToggleButtons::make('payment_options.bank_transfer')->label('Transferencia o Nequi')
                            ->options([PaymentOptions::ACTIVE => 'Activa', PaymentOptions::HIDDEN => 'Oculta'])->inline()->required(),
                        ToggleButtons::make('payment_options.cash_on_delivery')->label('Contra entrega')
                            ->options([PaymentOptions::ACTIVE => 'Activa', PaymentOptions::HIDDEN => 'Oculta'])->inline()->required()
                            ->helperText('Además, cada zona de envío decide si permite contra entrega.'),
                        ToggleButtons::make('payment_options.gateway')->label('Pago en línea (PSE, tarjeta)')
                            ->options([PaymentOptions::SOON => 'Pronto (anuncio)', PaymentOptions::HIDDEN => 'Oculta'])->inline()->required(),
                        ToggleButtons::make('payment_options.installments')->label('Paga a cuotas')
                            ->options([PaymentOptions::SOON => 'Pronto (anuncio)', PaymentOptions::HIDDEN => 'Oculta'])->inline()->required(),
                        TextInput::make('payment_options.installments_providers')->label('Entidades de crédito que se anuncian')
                            ->maxLength(80)->placeholder('Addi, Sistecrédito')->columnSpanFull(),
                        // Medios propios (D-56): el administrador los crea sin depender de desarrollo.
                        Repeater::make('payment_options.custom')->label('Tus medios de pago')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Crea los que necesites, por ejemplo «Sistema de separado». El cliente los elige al pedir y el pedido queda con ese nombre; los pagos se registran en el pedido como siempre (puedes registrar varios abonos). Apágalo para dejar de ofrecerlo sin borrarlo.')
                            ->columnSpanFull()
                            ->columns(['default' => 1, 'md' => 6])
                            ->maxItems(PaymentOptions::MAX_CUSTOM)
                            ->addActionLabel('Agregar medio de pago')
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(fn (array $state) => filled($state['name'] ?? null) ? $state['name'].(($state['active'] ?? true) ? '' : ' (apagado)') : 'Nuevo medio de pago')
                            ->defaultItems(0)
                            ->schema([
                                Hidden::make('key'),
                                TextInput::make('name')->label('Nombre')->required()->maxLength(40)->placeholder('Sistema de separado')->columnSpan(['md' => 2]),
                                TextInput::make('description')->label('Explicación para el cliente')->maxLength(200)
                                    ->placeholder('Separa con el 30 % y paga el resto en abonos; te lo entregamos al completar el pago.')->columnSpan(['md' => 3]),
                                Toggle::make('active')->label('Activo')->default(true)->inline(false),
                            ]),
                    ]),

                Section::make('Pasarela de pago')
                    ->description('Comisión que cobra la pasarela por cada venta. Déjala en 0 mientras no haya pasarela.')
                    ->columns(2)
                    ->schema([
                        Fields::percent('payment_fee_percent', 'Comisión porcentual')->required(),
                        Fields::money('payment_fee_fixed', 'Comisión fija por venta')->required(),
                    ]),

                Section::make('Disponibilidad de proveedores')
                    ->schema([
                        TextInput::make('availability_stale_days')->label('Días sin actualizar para marcar «Desactualizada»')
                            ->numeric()->minValue(1)->maxValue(365)
                            ->helperText('Vacío = no se marca automáticamente (decisión D-10).'),
                    ]),

                Section::make('Vendedores y comisiones')
                    ->description('Cada vendedor tiene su enlace. La comisión queda «Por pagar» cuando el pedido se completa.')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('commission_basis')->label('La comisión se calcula')
                            ->options(CommissionBasis::class)->inline()->required()->columnSpanFull()
                            ->helperText('Aplica a los pedidos nuevos.')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Sobre la ganancia: venta − IVA − costo del proveedor − gastos (flete, empaque, pasarela, envío incluido, otros) − descuentos − mensajería que asume la tienda. Si no hay ganancia, no hay comisión. Los pedidos anteriores conservan su base.'),
                        Fields::percent('default_commission_rate', '% de comisión general')
                            ->helperText('Vacío = sin comisión hasta definirla. Cada vendedor puede tener su propio %.'),
                        TextInput::make('referral_days')->label('Días que dura el enlace')->numeric()->integer()->minValue(1)->maxValue(180)->required()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Si el cliente compra dentro de estos días después de entrar por el enlace, la venta es del vendedor.'),
                    ]),

                Section::make('Bono de bienvenida')
                    ->description('Se le da a cada cliente nuevo al crear su cuenta. El aviso de la tienda «Regístrate y gana» muestra este valor.')
                    ->columns(['default' => 1, 'sm' => 3])
                    ->schema([
                        TextInput::make('welcome_bonus_amount')->label('Valor del bono')->numeric()->integer()->minValue(0)->maxValue(5_000_000)->prefix('$')
                            ->placeholder('Sin bono')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Vacío o 0 = sin bono de bienvenida; el aviso invita a registrarse para recibir promociones. Se descuenta de los productos, nunca del envío.'),
                        TextInput::make('welcome_bonus_min_purchase')->label('Compra mínima')->numeric()->integer()->minValue(0)->prefix('$')->placeholder('Sin mínimo'),
                        TextInput::make('welcome_bonus_days')->label('Días de vigencia')->numeric()->integer()->minValue(1)->maxValue(365)->placeholder('Sin vencimiento'),
                        Toggle::make('welcome_invite_enabled')->label('Mostrar el aviso «Regístrate y gana»')->inline(false)->live()
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Sale a los visitantes sin sesión unos segundos después de entrar, una vez por visita.'),
                        TextInput::make('welcome_invite_hours')->label('Volver a mostrarlo cada')->numeric()->integer()->minValue(1)->maxValue(720)->suffix('horas')->required()
                            ->visible(fn (Get $get) => (bool) $get('welcome_invite_enabled'))
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Si el visitante lo cierra, no le vuelve a salir hasta que pasen estas horas. 24 = un día, 168 = una semana.'),
                    ]),

                Section::make('Automatización')
                    ->description('Reglas que trabajan solas después de cada sincronización. Todo queda en el historial como «automático».')
                    ->columns(2)
                    ->schema([
                        Toggle::make('auto_reprice_on_cost_increase')->label('Subir el precio si el costo del proveedor lo deja bajo el mínimo')
                            ->helperText('Nunca baja precios solo: si el costo baja, solo te avisa.'),
                        Toggle::make('auto_pause_out_of_stock')->label('Marcar «Agotado» lo que el proveedor deja de publicar')
                            ->helperText('Se reactiva solo cuando vuelve. No aplica si tienes stock propio.'),
                        TextInput::make('supplier_confirmation_hours')->label('Horas que dura el enlace al proveedor')->numeric()->integer()->minValue(1)->maxValue(168)->required(),
                    ]),

                Section::make('Datos de pago')
                    ->description('Se muestran al cliente cuando confirmamos su pedido (página de seguimiento y mensaje de WhatsApp). Ahí mismo sube su comprobante.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('bank_name')->label('Banco')->maxLength(60),
                        Select::make('bank_account_type')->label('Tipo de cuenta')->options(['Ahorros' => 'Ahorros', 'Corriente' => 'Corriente'])->native(false),
                        TextInput::make('bank_account_number')->label('Número de cuenta')->maxLength(30),
                        TextInput::make('bank_account_holder')->label('Titular')->maxLength(120),
                        TextInput::make('bank_account_document')->label('NIT o cédula del titular')->maxLength(30),
                        TextInput::make('nequi_number')->label('Nequi')->tel()->maxLength(15)->placeholder('3001234567'),
                        TextInput::make('bre_b_key')->label('Llave Bre-B')->maxLength(80)->placeholder('3001234567 o @icomez')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'La que registraste en tu banco: celular, cédula, correo o alfanumérica (@...). El cliente puede transferir desde cualquier banco o billetera.'),
                    ]),

                Section::make('Contacto de la tienda')
                    ->columns(2)
                    ->schema([
                        TextInput::make('whatsapp_number')->label('WhatsApp de ventas')->tel()->required()
                            ->placeholder('573001234567')->regex('/^57\d{10}$/')
                            ->validationMessages(['regex' => 'Usa el formato 57 + número de 10 dígitos, sin espacios.']),
                        TextInput::make('email')->label('Correo de contacto')->email(),
                        TextInput::make('city')->label('Ciudad'),
                        TextInput::make('address')->label('Dirección'),
                        TextInput::make('legal_name')->label('Razón social'),
                        TextInput::make('tax_id')->label('NIT'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getFormContentComponent()]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')->label('Guardar configuración')->submit('save')->keyBindings(['mod+s']),
                ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        if (! PaymentOptions::hasActiveMethod((array) ($data['payment_options'] ?? []))) {
            Notification::make()->danger()->title('Deja al menos un medio de pago activo')
                ->body('Transferencia, contra entrega o uno de tus medios debe quedar activo; si no, los clientes no podrían pedir.')->send();

            return;
        }

        $data['payment_options'] = PaymentOptions::normalize((array) $data['payment_options']);
        $this->organization()->update($data);

        Notification::make()->success()->title('Configuración guardada')->send();
    }

    private function organization(): Organization
    {
        return app(CurrentOrganization::class)->getOrFail();
    }
}

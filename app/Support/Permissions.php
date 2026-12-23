<?php

namespace App\Support;

/**
 * Catálogo de permisos (módulo.acción) y roles de la Fase 1 (sección 6).
 * Es la fuente única: el seeder sincroniza la base de datos con estas listas.
 */
final class Permissions
{
    public const SUPER_ADMIN = 'super_admin';

    /** @var array<string, string> permiso => descripción */
    public const ALL = [
        'suppliers.view' => 'Ver proveedores',
        'suppliers.create' => 'Crear proveedores',
        'suppliers.update' => 'Editar proveedores',
        'suppliers.delete' => 'Eliminar proveedores',
        'categories.view' => 'Ver categorías',
        'categories.manage' => 'Crear, editar y ordenar categorías',
        'products.view' => 'Ver productos',
        'products.create' => 'Crear productos',
        'products.update' => 'Editar productos',
        'products.delete' => 'Archivar o eliminar productos',
        'products.approve' => 'Aprobar o rechazar productos',
        'products.publish' => 'Publicar, pausar y despublicar productos',
        'offers.view_costs' => 'Ver costos y ofertas de proveedores',
        'offers.manage' => 'Crear y editar ofertas de proveedores',
        'catalog_sync.manage' => 'Configurar y ejecutar la sincronización de catálogos de proveedores',
        'prices.update' => 'Cambiar precios de venta',
        'prices.below_minimum' => 'Vender por debajo del precio mínimo',
        'inventory.adjust' => 'Registrar movimientos de inventario propio',
        'orders.view' => 'Ver pedidos y clientes',
        'orders.create' => 'Registrar pedidos de WhatsApp, redes o venta directa',
        'orders.manage' => 'Confirmar, procesar y completar pedidos',
        'orders.cancel' => 'Cancelar pedidos',
        'orders.logistics' => 'Cambiar el estado logístico de los pedidos',
        'payments.register' => 'Registrar pagos manuales con comprobante',
        'payments.approve' => 'Aprobar o rechazar pagos',
        'bonuses.manage' => 'Dar y anular bonos de descuento a clientes',
        'shipping.manage' => 'Zonas y tarifas de envío',
        'settings.manage' => 'Configuración comercial de la organización',
        'storefront.manage' => 'Diseño de la tienda: apariencia, banners y secciones del inicio',
        // Temas visuales de la tienda (ADR-019). Solo cambian la presentación, nunca la lógica.
        'themes.view' => 'Temas visuales: ver los temas y su historial',
        'themes.select' => 'Temas visuales: elegir un tema como borrador',
        'themes.customize' => 'Temas visuales: ajustar el borrador del tema',
        'themes.preview' => 'Temas visuales: ver la vista previa sin publicar',
        'themes.publish' => 'Temas visuales: publicar el tema en la tienda',
        'themes.restore' => 'Temas visuales: volver a una versión anterior o al tema original',
        'themes.manage_global' => 'Temas visuales: administrar la configuración global',
        'themes.manage_permissions' => 'Temas visuales: asignar permisos de temas a roles',
        'themes.manage_storefront' => 'Temas visuales: escaparates por vendedor (fase 2)',
        'reports.view' => 'Ver estadísticas de ventas, visitas, productos y vendedores',
        'commissions.manage' => 'Configurar y pagar comisiones de vendedores',
        'users.manage' => 'Administrar usuarios, proveedores con acceso y solicitudes de vendedores',
        'audit.view' => 'Ver auditoría',
        'system.view' => 'Ver el estado del sistema: cola de trabajos, caché y Redis',
    ];

    /**
     * Permisos por rol. super_admin no se lista: tiene acceso total por Gate::before.
     * Roles de fases futuras (vendedor, proveedor…) se agregan en su fase.
     *
     * @var array<string, array{label: string, permissions: list<string>}>
     */
    public const ROLES = [
        'admin' => ['label' => 'Administrador', 'permissions' => ['*']],
        'operations' => ['label' => 'Operaciones', 'permissions' => [
            'suppliers.view', 'categories.view', 'products.view', 'products.update', 'offers.view_costs', 'inventory.adjust',
            'orders.view', 'orders.create', 'orders.manage', 'orders.cancel', 'orders.logistics',
        ]],
        'purchasing' => ['label' => 'Compras', 'permissions' => [
            'suppliers.view', 'suppliers.create', 'suppliers.update', 'categories.view', 'products.view',
            'products.create', 'products.update', 'offers.view_costs', 'offers.manage', 'catalog_sync.manage',
        ]],
        'inventory' => ['label' => 'Inventario', 'permissions' => [
            'products.view', 'offers.view_costs', 'inventory.adjust',
        ]],
        'sales' => ['label' => 'Ventas', 'permissions' => [
            'categories.view', 'products.view', 'orders.view', 'orders.create', 'orders.manage', 'payments.register', 'reports.view',
        ]],
        'customer_service' => ['label' => 'Atención al cliente', 'permissions' => ['categories.view', 'products.view', 'orders.view', 'orders.create']],
        'logistics' => ['label' => 'Logística', 'permissions' => [
            'suppliers.view', 'products.view', 'orders.view', 'orders.logistics', 'shipping.manage',
        ]],
        'finance' => ['label' => 'Finanzas', 'permissions' => [
            'suppliers.view', 'products.view', 'offers.view_costs', 'audit.view',
            'orders.view', 'payments.register', 'payments.approve', 'reports.view', 'commissions.manage',
        ]],
        'marketing' => ['label' => 'Marketing', 'permissions' => [
            'categories.view', 'categories.manage', 'products.view', 'products.update', 'products.publish', 'storefront.manage', 'reports.view',
            'themes.view', 'themes.select', 'themes.customize', 'themes.preview',
        ]],
    ];

    /**
     * Roles de portal (ADR-011): no tienen permisos del panel y nunca entran a /admin.
     *
     * @var array<string, string>
     */
    public const PORTAL_ROLES = [
        'customer' => 'Cliente',
        'seller' => 'Vendedor',
        'supplier' => 'Proveedor',
        'courier' => 'Mensajero',
    ];

    /**
     * Qué hace cada rol, en palabras simples, para el formulario de usuarios (D-63).
     *
     * @var array<string, string>
     */
    public const DESCRIPTIONS = [
        'super_admin' => 'Todo, incluso crear otros superadministradores.',
        'admin' => 'Todo el panel: usuarios, costos, pagos y configuración.',
        'operations' => 'Pedidos, inventario y logística del día a día.',
        'purchasing' => 'Proveedores, productos, costos y sincronización de catálogos.',
        'inventory' => 'Stock propio y ajustes de inventario.',
        'sales' => 'Crear y gestionar pedidos, registrar pagos, ver reportes.',
        'customer_service' => 'Ver productos y pedidos, crear pedidos para clientes.',
        'logistics' => 'Despachos, envíos y zonas de entrega.',
        'finance' => 'Pagos, aprobaciones, comisiones, costos y auditoría.',
        'marketing' => 'Tienda, temas, categorías y publicar productos.',
        'seller' => 'Su enlace de ventas, sus pedidos y comisiones.',
        'courier' => 'Las entregas que se le asignan y los cobros contra entrega.',
        'supplier' => 'Su lista de precios y guías de despacho. Va solo.',
        'customer' => 'Su cuenta de compras en la tienda. Va solo.',
    ];

    /**
     * Roles que no se combinan con ningún otro: son personas de afuera (D-63).
     *
     * @var list<string>
     */
    public const EXCLUSIVE_ROLES = ['supplier', 'customer'];

    public static function roleLabel(string $role): string
    {
        return match (true) {
            $role === self::SUPER_ADMIN => 'Superadministrador',
            isset(self::PORTAL_ROLES[$role]) => self::PORTAL_ROLES[$role],
            default => self::ROLES[$role]['label'] ?? $role,
        };
    }

    /** Rol del personal de IComez (con acceso al panel). */
    public static function isStaffRole(string $role): bool
    {
        return $role === self::SUPER_ADMIN || isset(self::ROLES[$role]);
    }
}

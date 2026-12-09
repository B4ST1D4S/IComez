# Revisión de seguridad de IComez

**Fecha:** 9 de diciembre de 2026  
**Tipo:** revisión estática, de alcance acotado  
**Estado:** se identificó un hallazgo pendiente de corrección

## Hallazgo

### MEDIO — Entrega sin autorización persistida para pedidos con saldo pendiente

- **Archivos:** `app/Livewire/Store/CourierDeliveries.php` (líneas 137-158) y `app/Domain/Deliveries/Actions/CompleteDelivery.php` (líneas 95-105).
- **Confianza:** 9/10.
- **Descripción:** un mensajero asignado puede completar como entregado un pedido no contra entrega que aún tiene saldo. La interfaz permite el flujo solo cuando la tienda lo autoriza, pero el componente pasa esa autorización como un booleano controlable por el cliente y la acción de dominio confía en ese valor sin comprobar una autorización persistida ni validar el permiso del personal que la concedió.
- **Impacto:** un pedido puede registrarse como entregado sin que se haya cobrado el saldo y sin constancia verificable de aprobación de la tienda.
- **Corrección recomendada:** registrar la autorización en el servidor por medio de personal con permiso apropiado y validarla dentro de la acción de dominio al completar la entrega. No aceptar un booleano del navegador como prueba de autorización.

## Alcance y limitaciones

Esta revisión fue estática y acotada; no constituye una certificación de seguridad ni garantiza que no existan otros problemas. No se inspeccionó el entorno de producción ni sus secretos. No se pudo ejecutar `composer audit --locked` porque Composer no estaba disponible en el entorno de revisión. Los valores de producción como `APP_DEBUG=false`, HTTPS y cookies seguras deben verificarse en el entorno de despliegue.

## Siguientes pasos

1. Corregir el hallazgo y agregar una prueba que demuestre que un mensajero no puede omitir la autorización del personal.
2. Ejecutar `composer audit --locked` en un entorno con Composer disponible.
3. Revisar la configuración real de producción y probar los respaldos y su restauración antes de abrir la tienda al público.

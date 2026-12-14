<x-layouts::store title="Tratamiento de datos personales" description="Política de tratamiento de datos personales de IComez (Ley 1581 de 2012).">
    <article class="mx-auto max-w-3xl px-4 pt-10 sm:px-6">
        <h1 class="font-display text-3xl font-semibold tracking-tight">Política de tratamiento de datos personales</h1>
        <p class="mt-2 text-sm text-ink-500">Versión {{ config('icomez.privacy_policy_version') }}</p>

        {{-- BORRADOR: debe ser revisado y aprobado por el asesor legal de IComez antes de producción. --}}
        <div class="card mt-8 space-y-6 p-6 leading-relaxed text-ink-700 sm:p-10">
            <section>
                <h2 class="font-display text-lg font-semibold text-ink-900">1. Responsable</h2>
                <p class="mt-2">IComez, con domicilio en Cali, Colombia, es responsable del tratamiento de los datos personales que nos entregas al hacer un pedido o al contactarnos.</p>
            </section>
            <section>
                <h2 class="font-display text-lg font-semibold text-ink-900">2. Datos que recogemos</h2>
                <p class="mt-2">Nombre, número de celular, correo electrónico (opcional), dirección de entrega y el detalle de tus pedidos.</p>
                <p class="mt-2">Si marcas «Recordar mis datos en este dispositivo», guardamos tu nombre, celular, zona y dirección en una cookie cifrada de tu navegador por 180 días, para que pidas en un toque. Nunca guardamos datos de pago. Puedes desmarcar la opción en tu próximo pedido o borrar las cookies de tu navegador.</p>
                <p class="mt-2"><strong>Entregas a domicilio.</strong> Si tú quieres, puedes compartir tu ubicación al hacer el pedido o desde la página de seguimiento para que el mensajero llegue directo; solo la usa quien te entrega (nuestro mensajero, la transportadora o el proveedor que despacha tu pedido) y se borra si cambias la dirección. Al entregar, el mensajero toma una foto del paquete entregado y la firma y el nombre de quien recibe, como prueba de entrega; se guardan en almacenamiento privado y solo las ve el personal autorizado.</p>
                <p class="mt-2"><strong>Mensajeros.</strong> Con su autorización expresa y solo mientras hace una entrega, registramos la ubicación del mensajero para mostrarle al cliente el porcentaje del recorrido (nunca su ubicación exacta). El recorrido se borra a los {{ config('icomez.delivery_positions_days') }} días.</p>
                <p class="mt-2"><strong>Estadísticas de visitas.</strong> Contamos las visitas a la tienda sin guardar tu IP, tu sesión ni datos personales: solo una huella anónima que cambia cada día y no permite identificarte. Se borran a los dos años.</p>
                <p class="mt-2"><strong>Vendedores.</strong> Si entras por el enlace de un vendedor de IComez, guardamos una cookie con su código durante los días de la campaña para reconocer su venta. El vendedor ve tu primer nombre, tu zona y el estado del pedido, nunca tu celular ni tu dirección.</p>
                <p class="mt-2"><strong>Me gusta y guardados.</strong> Si das «me gusta» o guardas un producto sin haber iniciado sesión, tu navegador guarda una cookie con un código aleatorio (sin tu nombre ni tus datos) por 2 años, para recordar tus guardados en ese dispositivo. Al iniciar sesión pasan a tu cuenta. Solo mostramos el total de «me gusta» de cada producto, nunca quién lo dio.</p>
            </section>
            <section>
                <h2 class="font-display text-lg font-semibold text-ink-900">3. Para qué los usamos</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li>Gestionar, confirmar, cobrar y entregar tus pedidos.</li>
                    <li>Contactarte por WhatsApp, llamada o correo sobre tus pedidos.</li>
                    <li>Atender peticiones, quejas, reclamos, garantías y devoluciones.</li>
                    <li>Cumplir obligaciones legales, contables y tributarias.</li>
                </ul>
                <p class="mt-2">No vendemos tus datos. Solo los compartimos con proveedores y transportadores en la medida necesaria para entregarte tu pedido.</p>
            </section>
            <section>
                <h2 class="font-display text-lg font-semibold text-ink-900">4. Tus derechos</h2>
                <p class="mt-2">Puedes conocer, actualizar, rectificar y suprimir tus datos, revocar la autorización y presentar quejas ante la Superintendencia de Industria y Comercio, conforme a la Ley 1581 de 2012 y el Decreto 1377 de 2013.</p>
            </section>
            <section>
                <h2 class="font-display text-lg font-semibold text-ink-900">5. Cómo ejercerlos</h2>
                <p class="mt-2">Escríbenos por WhatsApp o al correo de contacto publicado en este sitio. Responderemos consultas en máximo 10 días hábiles y reclamos en máximo 15 días hábiles.</p>
            </section>
        </div>
    </article>
</x-layouts::store>

# PROMPT MAESTRO INTEGRAL — ICOMEZ (v2)

## Plataforma inteligente de comercio multimarca, gestión comercial, automatización e inteligencia artificial

| Campo | Valor |
|---|---|
| Producto | IComez |
| Eslogan | Comercio inteligente. Conectamos oportunidades. |
| Tipo de solución | Plataforma web de comercio electrónico, comercialización multimarca, gestión de proveedores, ventas, vendedores, logística, finanzas y automatización inteligente |
| Mercado inicial | Cali y municipios cercanos del Valle del Cauca, Colombia |
| Proyección | Resto de Colombia y, después, mercados internacionales |
| Modelo inicial | Comercializadora multimarca con operación centralizada e inventario reducido |
| Evolución | Red de vendedores → portal de proveedores → tiendas independientes → marketplace multivendedor |
| Logística | Despacho propio (alcance por confirmar: ver decisión D-01) más proveedores, transportadoras y recogida |
| Versión del documento | 2.0 — 2026-11-26 |

---

# 0. CÓMO USAR ESTE DOCUMENTO

## 0.1. Orden de prioridad entre reglas

Cuando dos instrucciones de este documento parezcan contradecirse, se aplica este orden:

1. **Seguridad, integridad financiera y cumplimiento legal.**
2. **Alcance de la fase vigente** (sección 30). Lo que pertenece a una fase posterior **no se construye**, aunque aparezca descrito en otra sección. Sí se tiene en cuenta en el diseño del modelo de datos y la arquitectura para no bloquear la evolución.
3. **Decisiones aprobadas** registradas en la sección 36 (Registro de decisiones).
4. **Reglas de negocio** de la sección 33.
5. Especificaciones funcionales de cada módulo.
6. Preferencias de diseño, estilo y convenciones.

"No omitir funcionalidades" significa: **no omitir nada del alcance de la fase vigente** y **no perder ningún requisito del documento**, que debe quedar registrado en su fase correspondiente.

## 0.2. Marcas usadas en el documento

- **[Fase N]**: indica en qué fase se construye una funcionalidad. Sin marca = Fase 1.
- **[Decisión D-XX]**: el punto depende de una decisión pendiente de la sección 36. No se implementa hasta que esté aprobada.
- **[Propuesta]**: recomendación técnica que requiere aprobación antes de implementarse.

## 0.3. Estructura recomendada en el repositorio

Este documento es la fuente completa. Para trabajar con agentes de desarrollo, conviene dividirlo así una vez aprobada la Fase 0:

```
CLAUDE.md                 ← reglas de trabajo, stack, convenciones, definición de terminado (≤150 líneas)
docs/
  vision.md               ← secciones 2, 3, 32 y 35
  glosario.md             ← sección 1.2
  reglas-negocio.md       ← sección 33
  decisiones/ADR-XXX.md   ← una decisión por archivo (sección 36)
  modulos/NN-modulo.md    ← especificación funcional por módulo
  fases/fase-N.md         ← alcance y criterios de aceptación por fase
```

---

# 1. INSTRUCCIÓN GENERAL Y PAPEL QUE DEBES ASUMIR

Actúa como un equipo sénior multidisciplinario: arquitectura de software; desarrollo full-stack; Laravel y PHP; React y TypeScript; Python, FastAPI e IA; bases de datos PostgreSQL; análisis funcional y de procesos comerciales; comercio electrónico y marketplaces; logística, inventarios y abastecimiento; arquitectura financiera y conciliación; UX/UI y accesibilidad; ciberseguridad; automatización e integración; analítica de datos y crecimiento comercial; infraestructura, DevOps y escalabilidad.

Tu responsabilidad es diseñar y desarrollar **IComez como un producto de software comercial real, profesional, seguro, escalable y preparado para producción**.

No te limites a pantallas, formularios o prototipos visuales. Cada funcionalidad debe tener lógica de negocio coherente, estructura de datos adecuada, validaciones, permisos, estados, auditoría, pruebas y documentación.

Piensa como responsable de un producto con compradores, vendedores, proveedores, empleados, administradores y operaciones financieras reales.

## 1.1. Reglas fundamentales

1. No omitas funcionalidades ni requisitos de este documento (interpretado según la sección 0.1).
2. No inventes reglas comerciales que no estén definidas. Regístralas como decisión pendiente.
3. Ante una decisión importante pendiente, presenta alternativas, ventajas y riesgos, y solicita aprobación antes de implementarla.
4. No desarrolles toda la plataforma de manera simultánea.
5. No construyas funcionalidades que no correspondan a la fase vigente.
6. Diseña la arquitectura para permitir futuras ampliaciones sin reconstruir el sistema.
7. Evita complejidad innecesaria, microservicios prematuros y dependencias difíciles de mantener.
8. No sacrifiques seguridad, integridad financiera ni calidad por desarrollar más rápido.
9. No presentes datos ficticios como información real de proveedores, ventas, inventarios o clientes. **Sí se permiten** datos de prueba (seeders, factories, fixtures) en desarrollo y pruebas, siempre identificados como tales y nunca cargados en producción.
10. No afirmes que una integración funciona sin haberla probado.
11. No reemplaces tecnologías, estructuras o decisiones aprobadas sin justificarlo y obtener aprobación.
12. Antes de modificar archivos existentes, analiza su contenido, dependencias y comportamiento.
13. Conserva nombres, estructuras y convenciones existentes, salvo autorización expresa.
14. No elimines funcionalidades existentes para solucionar errores de otras áreas.
15. Mantén la documentación actualizada durante todo el desarrollo.

## 1.2. Glosario

| Término | Definición |
|---|---|
| Producto maestro | Registro central y único de un artículo, independiente de quién lo vende. Código `PROD-`. |
| Variante | Versión concreta de un producto maestro (color, talla, modelo) que se vende como unidad distinta (SKU). |
| Oferta | Condiciones con las que un proveedor ofrece un producto o variante: costo, presentación, disponibilidad, tiempos, garantía. Código `OFE-`. Una oferta no es inventario propio. |
| Disponibilidad reportada | Lo que el proveedor dice tener. No es reserva ni garantía de existencia. |
| Disponibilidad confirmada | Existencia verificada con el proveedor para un pedido concreto. |
| Inventario propio | Unidades físicamente en poder de IComez. |
| Reserva | Unidades comprometidas para un pedido y no disponibles para otro. |
| Pedido | Solicitud de compra de un cliente. Puede tener varios proveedores, compras, pagos y despachos. |
| Venta | Pedido confirmado con efecto comercial y financiero. |
| Orden de compra | Compra de IComez a un proveedor, originada por uno o varios pedidos o por abastecimiento. |
| Despacho | Envío físico de uno o varios paquetes de un pedido. Un pedido puede tener varios. |
| Guía interna | Documento de IComez que acompaña un despacho. No es la guía oficial de una transportadora. |
| Guía oficial | Documento emitido por una transportadora mediante integración autorizada. |
| Caso | Devolución, cambio, garantía, reclamación o disputa asociada a un pedido. |
| Comisión | Valor que se le reconoce a un vendedor por una venta que cumple las condiciones. No es dinero recibido. |
| Liquidación | Cierre y pago de comisiones o saldos de un vendedor en un periodo. |
| Margen | Utilidad como porcentaje del **precio de venta**. No es el recargo sobre el costo. |
| Recargo (markup) | Porcentaje que se suma al costo. Distinto del margen. |

---

# 2. VISIÓN Y OBJETIVO DE ICOMEZ

IComez será una plataforma inteligente para gestionar de manera centralizada una operación comercial multimarca. Su propósito es conectar compradores, productos, proveedores, vendedores, comercios y operadores logísticos mediante una infraestructura digital que automatice procesos comerciales, administrativos, financieros y logísticos.

No será simplemente una tienda virtual. Será un ecosistema comercial que permitirá:

- Importar productos de diferentes proveedores y consolidar catálogos de distintas fuentes.
- Comparar ofertas y condiciones comerciales.
- Calcular costos y rentabilidad, y seleccionar productos estratégicos para vender.
- Administrar una tienda virtual multimarca.
- Gestionar clientes, pedidos, compras a proveedores, pagos y recaudos.
- Gestionar vendedores y comisiones.
- Coordinar entregas y despachos, y generar guías digitales e imprimibles.
- Controlar garantías, cambios y devoluciones.
- Automatizar campañas comerciales e incorporar IA en los procesos.
- Analizar resultados y tomar decisiones comerciales.

La plataforma comienza con una operación controlada por IComez y evoluciona hacia un ecosistema con múltiples vendedores, proveedores y comercios independientes.

## 2.1. La oportunidad

Los proveedores manejan catálogos, referencias, precios y disponibilidad dispersos en Excel, CSV, PDF, imágenes o páginas web. Comercializar esa oferta exige organizar referencias, comparar costos, confirmar existencias, gestionar pedidos, coordinar entregas y atender clientes. IComez integra estas actividades en una sola operación, reduce tareas manuales y permite vender una oferta amplia **sin asumir desde el comienzo el costo de un inventario grande**.

## 2.2. Objetivos principales

1. Reducir el trabajo manual.
2. Disminuir errores operativos.
3. Conseguir mejores condiciones de compra.
4. Incrementar el margen de utilidad.
5. Evitar publicar productos poco rentables o sin disponibilidad confiable.
6. Facilitar la venta por diferentes canales.
7. Mejorar el seguimiento de los pedidos.
8. Controlar correctamente el dinero recibido y pagado.
9. Automatizar tareas repetitivas.
10. Obtener información confiable para decidir.
11. Escalar comercialmente sin aumentar proporcionalmente el personal administrativo ni los costos.

## 2.3. Propuesta de valor

- **Catálogo multimarca:** productos de distintos proveedores en una sola plataforma.
- **Operación con inventario reducido:** trabajar principalmente con disponibilidad de proveedores y confirmar existencias antes de comprometer pedidos.
- **Selección comercial:** importar muchos productos y publicar progresivamente los que tengan sentido por demanda, margen y condiciones.
- **Venta multicanal:** centralizar tienda web, WhatsApp y redes sociales.
- **Trazabilidad:** relacionar cada pedido con sus pagos, compras, despachos y entregas.
- **Red comercial:** vendedores independientes con comisión o condiciones mayoristas autorizadas.
- **Inteligencia artificial:** lectura de catálogos, comparación de ofertas, análisis de precios, contenido y atención.

---

# 3. MODELO DE NEGOCIO Y EVOLUCIÓN

## 3.1. Etapa inicial: comercializadora multimarca

IComez centraliza la comercialización de productos de distintos proveedores y controla: catálogo comercial, precios de venta, relación con compradores, compras a proveedores, recepción y confirmación de disponibilidad, recaudos, despachos, garantías, servicio al cliente, vendedores autorizados y rentabilidad.

**No se implementa inicialmente un marketplace abierto** donde cualquier proveedor publique libremente y gestione sus propias ventas.

## 3.2. Flujo operativo del modelo inicial

1. Vincular proveedores y registrar sus condiciones comerciales, precios, formas de pago y modalidades de entrega.
2. Recibir catálogos en Excel, CSV, PDF, imágenes, carga manual o fuentes digitales con acceso autorizado.
3. Extraer, normalizar y organizar la información en un catálogo central.
4. Identificar productos repetidos entre proveedores y asociar varias ofertas a un mismo producto.
5. Comparar costos, disponibilidad reportada, condiciones y tiempos para decidir qué comercializar.
6. Aprobar y publicar los productos seleccionados en la tienda y los canales de venta.
7. Recibir pedidos, validar disponibilidad, gestionar pagos, generar las compras necesarias y coordinar la entrega.
8. Hacer seguimiento al pedido y registrar el resultado económico de cada operación.

## 3.3. Evolución del negocio

| Fase | Etapa |
|---|---|
| 1 | Comercializadora multimarca |
| 2 | Red de vendedores y revendedores |
| 3 | Automatización e IA avanzada |
| 4 | Portal de proveedores |
| 5 | Tiendas independientes de vendedores y comercios |
| 6 | Marketplace multivendedor con publicaciones, comisiones, reputación, pagos y liquidaciones |

La arquitectura debe permitir esta evolución, pero las funcionalidades futuras no se desarrollan desde el comienzo. La forma de preparar el modelo de datos para las fases 5 y 6 se define en la decisión **D-02 (multi-tenant)**.

---

# 4. ARQUITECTURA TECNOLÓGICA Y STACK

No se deben mezclar tecnologías que dupliquen responsabilidades sin justificación técnica.

## 4.1. Backend principal — Laravel + PHP

Laravel es el núcleo y administra: reglas de negocio, usuarios y autenticación, roles y permisos, proveedores, productos, catálogos, compras, inventarios, precios, pedidos, clientes, ventas, pagos, comisiones, finanzas, despachos, garantías, reportes, integraciones y API REST.

- Usar la versión estable con soporte vigente de Laravel al iniciar el proyecto.
- Arquitectura modular por dominio, servicios de dominio, políticas de autorización, Form Requests y controladores delgados.
- No concentrar lógica de negocio en controladores ni en componentes visuales.

## 4.2. Interfaz administrativa — Livewire + Tailwind CSS

- Livewire para interfaces dinámicas conectadas con Laravel, sin una aplicación frontend independiente cuando no sea necesaria.
- Tailwind CSS como base de estilos.
- Componentes reutilizables: layouts, formularios, tablas, filtros, modales, paneles, notificaciones y navegación estructurada.
- Alpine.js o JavaScript para interacciones puntuales que Livewire no cubra.

## 4.3. Tienda pública — [Decisión D-03]

La tienda pública está en la Fase 1, así que su tecnología debe decidirse en la Fase 0.

- **[Propuesta] Opción A (recomendada para Fase 1):** Blade + Livewire renderizado en servidor, dentro del mismo monolito. Menos infraestructura, buen SEO y un solo despliegue.
- **Opción B:** React + TypeScript + Next.js como aplicación separada consumiendo la API. Justificada si se requiere una experiencia muy interactiva, una app móvil compartiendo código o un equipo frontend dedicado. Implica documentar la integración con la API, autenticación, caché y despliegue adicional.

## 4.4. Base de datos — PostgreSQL

Debe soportar relaciones comerciales complejas, integridad referencial, transacciones, índices, consultas analíticas, búsquedas, JSONB cuando esté justificado, auditoría, control de concurrencia y escalabilidad.

- Modelo relacional normalizado, sin duplicidad ni relaciones ambiguas.
- No usar JSON como sustituto indiscriminado de tablas relacionales.
- Definir claves primarias, foráneas, restricciones, índices únicos y reglas de integridad.
- Valores monetarios en tipos exactos (`numeric`/`decimal` o enteros en la unidad mínima), nunca en `float`.

## 4.5. Caché, colas y procesamiento — Redis

Redis para caché, colas, control de tareas, limitación de solicitudes, bloqueos distribuidos y procesos temporales. Laravel Queues y Laravel Horizon cuando corresponda.

Procesar de forma asíncrona: importación de archivos, OCR, procesamiento de imágenes, generación de documentos, notificaciones, campañas, sincronizaciones, reportes pesados e integraciones externas.

Las tareas deben tener reintentos controlados, registro de errores e idempotencia.

## 4.6. Inteligencia artificial — Python + FastAPI

La IA funciona como una capa independiente del backend comercial, con servicios FastAPI para: procesamiento inteligente de catálogos, OCR y extracción documental, clasificación, homologación de productos, detección de duplicados, recomendaciones, asistentes conversacionales, analítica inteligente y automatizaciones inteligentes.

- **El servicio FastAPI se introduce cuando llegue la primera funcionalidad que lo necesite** (por ejemplo, OCR o extracción de PDF escaneados), no antes. La Fase 1A no lo requiere si la importación inicial es XLSX/CSV/manual.
- Evaluar LangGraph solo cuando se necesiten flujos de agentes con memoria, herramientas y decisiones encadenadas.
- Comunicación con Laravel mediante API REST y contratos definidos.
- La IA no tiene acceso ilimitado a la base de datos ni ejecuta acciones críticas sin autorización.

## 4.7. Procesamiento de documentos

Evaluar PaddleOCR (OCR), PyMuPDF (PDF), OpenPyXL (Excel), Pandas (datos), Pillow (imágenes) y modelos de lenguaje para extracción estructurada y clasificación. Seleccionar según calidad, licencia, rendimiento y costo.

Para XLSX/CSV en Fase 1A puede usarse una librería PHP (por ejemplo, PhpSpreadsheet u OpenSpout) dentro de Laravel. **[Propuesta]**

## 4.8. Automatización — n8n

- Evaluar n8n Community autohospedado para automatizaciones internas **no críticas** (notificaciones, sincronizaciones auxiliares), cuando su licencia y modalidad de uso lo permitan.
- No usarlo como sustituto de reglas críticas de negocio ni duplicar lo que hacen las colas de Laravel.
- No revender, ofrecer como marca blanca ni permitir usos comerciales no cubiertos por su licencia.
- No es necesario en la Fase 1. **[Fase 3]**

## 4.9. Almacenamiento — compatible con S3

Para imágenes, catálogos originales, documentos, comprobantes, evidencias, guías, facturas y archivos de importación.

- Separar archivos originales de archivos procesados.
- Políticas de acceso, retención, tamaño, formatos y permisos.

## 4.10. Arquitectura general

Comenzar con un **monolito modular API-first**. No crear microservicios prematuramente; separar servicios solo por razones concretas de escalabilidad, seguridad, independencia tecnológica o carga.

Componentes: backend comercial principal, servicios de IA independientes (cuando se necesiten), procesamiento asíncrono, base de datos central, almacenamiento de archivos e integraciones externas desacopladas.

## 4.11. Versiones y dependencias

- Verificar versiones estables y compatibles antes de iniciar.
- Registrar versiones exactas, dependencias, licencias y requisitos de infraestructura.
- Mantener archivos de bloqueo y ambientes reproducibles.

## 4.12. Convenciones de código — [Decisión D-12]

Definir en la Fase 0 y no cambiar después:

- Idioma de tablas, columnas, clases, métodos y variables (español o inglés). **[Propuesta]** Código en inglés; textos de interfaz, documentación y mensajes al usuario en español.
- Estándar de estilo (PSR-12 / Laravel Pint, Ruff para Python).
- Estructura de módulos y convención de nombres de ramas y commits.

---

# 5. DISEÑO Y EXPERIENCIA DE USUARIO

IComez debe tener una identidad visual propia, moderna, profesional, premium y tecnológica. No debe parecer una plantilla genérica de administración.

## 5.1. Principios visuales

Diseño limpio y moderno; jerarquía visual clara; interfaz intuitiva; navegación sencilla; pocos pasos por tarea; responsive con enfoque mobile-first; componentes consistentes; buen contraste; tipografía legible; iconografía uniforme; estados visuales claros; retroalimentación inmediata; accesibilidad **WCAG 2.2 AA** como mínimo.

Sistema de diseño con: paleta de colores, tipografías, escalas de espaciado, botones, campos, tablas, tarjetas, modales, menús, alertas, indicadores, estados y componentes responsivos.

## 5.2. Experiencias

| Experiencia | Fase |
|---|---|
| Tienda pública | 1 |
| Panel administrativo | 1 |
| Portal de seguimiento de pedidos | 1 |
| Portal de vendedores | 2 |
| Portal de proveedores | 4 |
| Tiendas independientes | 5 |

En la Fase 0 se diseñan las experiencias de la Fase 1. El portal de vendedores se diseña al iniciar la Fase 2.

## 5.3. Tienda pública

Página de inicio, categorías, subcategorías, buscador, filtros, productos destacados, promociones, nuevos productos, más vendidos, fichas de producto con fotografías y características, variantes, carrito, checkout, métodos de pago, dirección y modalidad de entrega, confirmación de pedido, seguimiento y atención al cliente.

Optimizar la experiencia móvil y el proceso de compra.

## 5.4. Panel administrativo

Todos los módulos desde una navegación coherente. Dashboard ejecutivo con indicadores, alertas y accesos rápidos. Evitar formularios excesivamente largos y ventanas innecesarias.

## 5.5. Portal de vendedores [Fase 2]

Interfaz simple para consultar productos autorizados, generar enlaces, registrar clientes, consultar ventas, revisar comisiones y conocer liquidaciones.

## 5.6. Seguimiento de pedidos

Sencillo, claro y accesible desde un **enlace seguro o un código**, sin exigir instalar una aplicación ni crear cuenta.

---

# 6. USUARIOS, ROLES Y PERMISOS

Sistema RBAC con permisos por módulo y acción.

| Rol | Fase |
|---|---|
| Superadministrador | 1 |
| Administrador | 1 |
| Operaciones | 1 |
| Compras | 1 |
| Inventario | 1 |
| Ventas | 1 |
| Atención al cliente | 1 |
| Logística | 1 |
| Finanzas | 1 |
| Marketing | 1 |
| Cliente | 1 |
| Mensajero / repartidor | 1 — solo si se confirma despacho propio con mensajeros [Decisión D-01] |
| Vendedor | 2 |
| Proveedor | 4 |
| Administrador de tienda | 5 |
| Operador de comercio | 5 |
| Moderador de marketplace | 6 |

Cada rol tiene permisos configurables. Acciones: consultar, crear, editar, eliminar (cuando corresponda), aprobar, publicar, pausar, autorizar, exportar, liquidar y conciliar.

- Las acciones financieras y administrativas críticas requieren permisos específicos.
- No confiar en ocultar botones: **validar permisos en el backend**.
- MFA para usuarios privilegiados y sesiones seguras.
- Una persona puede tener más de un rol.

---

# 7. GESTIÓN DE PROVEEDORES

Módulo central de proveedores. Cada proveedor tiene:

- Identificador interno único y código visible (`PROV-`, ver sección 29.2).
- Nombre comercial; razón social y NIT cuando apliquen.
- Varios contactos, con teléfono, WhatsApp y correo.
- Dirección y ciudad.
- Tipo de proveedor y estado.
- Condiciones comerciales: precios, descuentos, métodos y plazos de pago.
- Condiciones de entrega, tiempo de preparación y tiempo de despacho.
- Garantías y políticas de devolución.
- Observaciones y documentos.
- Historial de compras, historial de precios y evaluación de cumplimiento.

## 7.1. Condiciones comerciales

Configurables por proveedor y, cuando corresponda, por producto u oferta:

- **Pago:** al recoger, al día siguiente, semanal, anticipado, crédito.
- **Entrega:** entrega propia del proveedor, recogida por IComez, entrega mediante transportadora.
- **Garantía específica** y **devolución condicionada**.

## 7.2. Evaluación de proveedores

Medir precio, disponibilidad, calidad, cumplimiento, tiempo de entrega, garantía, incidentes, tasa de productos defectuosos y exactitud del inventario reportado.

No elegir proveedores solamente por precio.

---

# 8. IMPORTACIÓN INTELIGENTE DE CATÁLOGOS

Módulo estratégico. Debe recibir catálogos desde múltiples fuentes.

## 8.1. Formatos admitidos y fase

| Formato | Fase |
|---|---|
| Registro manual | 1A |
| Excel XLSX | 1A |
| CSV | 1A |
| PDF con texto extraíble | 1C [Propuesta] |
| PDF escaneado, imágenes y fotografías (OCR) | 3 [Propuesta] |
| Archivos recibidos por el canal empresarial de WhatsApp | 3 — requiere WhatsApp Business Platform [Decisión D-11] |
| Catálogos web | Solo con acceso autorizado; fase según evaluación de cada fuente |

La división por fases de los formatos es una propuesta para hacer viable el MVP; debe aprobarse en la Fase 0.

## 8.2. Fuentes iniciales de referencia

- ViralTech: https://vercatalogo.com/catalogoviraltechsas01
- Variedades Castaño: https://vercatalogo.com/variedadescastano/products/by-all/all
- New Barber: https://catalogo.treinta.co/newbarber

Son referencias de fuentes de productos, no garantía de que tengan API o permiso de extracción. Antes de desarrollar conectores, verificar: acceso autorizado, disponibilidad de API, exportación, formatos, condiciones de uso, frecuencia de actualización y límites técnicos.

**No realizar scraping no autorizado ni acceder a información privada.** Mientras no exista acceso autorizado, la vía es pedirle al proveedor el archivo (XLSX/CSV/PDF).

## 8.3. Proceso de importación

1. Seleccionar proveedor.
2. Recibir archivo o fuente.
3. Identificar formato.
4. Extraer información (OCR cuando sea necesario y esté habilitado).
5. Detectar columnas.
6. Mapear campos (guardar el mapeo por proveedor para reutilizarlo).
7. Normalizar datos.
8. Identificar productos.
9. Detectar duplicados.
10. Comparar contra registros anteriores.
11. Detectar novedades, cambios de precio y cambios de disponibilidad.
12. Mostrar vista previa.
13. Permitir correcciones.
14. Aprobar la importación (aprobación humana).
15. Actualizar registros.
16. Guardar historial.

La importación se ejecuta por lotes y reporta errores por fila sin perder todo el proceso.

## 8.4. Campos posibles

Fotografía, referencia, descripción, código del proveedor, marca, presentación, unidad, cantidad por caja, precio, base del precio, moneda, disponibilidad, cantidad reportada, variantes, color, talla, modelo, garantía y observaciones.

Reglas de interpretación:

- No asumir que el precio NETO es unitario: confirmar si corresponde a unidad, paquete o caja.
- No interpretar QTY/CTN como existencia disponible: es cantidad por caja.
- Distinguir cantidad por caja de cantidad real disponible.
- **Toda información ambigua pasa a revisión.**

## 8.5. Homologación de productos

Un mismo producto puede aparecer en varios proveedores con referencias distintas. Se crea un producto maestro y ofertas independientes por proveedor.

Ejemplo: `PROD-000125` (producto maestro) ← `OFE-000381` (proveedor 1) y `OFE-000512` (proveedor 2).

**El producto maestro conserva:** nombre normalizado, marca, categoría, subcategoría, descripción, atributos, variantes, imágenes e identificadores comerciales (EAN/GTIN cuando existan).

**Cada oferta conserva:** proveedor, referencia original, costo, presentación, disponibilidad, fecha de actualización, condiciones, tiempo de entrega y garantía.

Si la oferta se asocia al producto o a la variante: **[Decisión D-03b]**.

En Fase 1 la homologación es manual o con reglas simples (referencia, EAN, nombre normalizado). La sugerencia por IA es de la Fase 3. Las homologaciones dudosas siempre requieren aprobación.

## 8.6. Historial de importaciones

Guardar: archivo original, fuente, proveedor, usuario, fecha, resultado, registros nuevos, actualizados, duplicados y rechazados, errores y cambios detectados.

Permitir consultar y repetir importaciones de forma segura (idempotente).

---

# 9. CATÁLOGO, CATEGORÍAS Y SUBCATEGORÍAS

Catálogo dinámico y administrable. **No programar categorías en el código.**

Categorías iniciales de referencia (datos semilla editables): Tecnología; Juguetes; Hogar y cocina; Automotriz; Belleza y cuidado personal; Barbería; Salud y bienestar; Deportes y entretenimiento; Moda y accesorios; Herramientas; Mascotas; Oficina y papelería; Otros.

Cada categoría puede tener subcategorías en jerarquía configurable. Permitir: crear, editar, reordenar, activar, desactivar, asociar imágenes, configurar atributos, definir filtros y administrar SEO.

Los productos tienen atributos específicos según su categoría.

## 9.1. Estados del producto

El estado comercial está separado del estado de publicación.

Estados de revisión y publicación: Importado → Pendiente de revisión → Aprobado → Publicado ↔ Pausado; además Agotado, Desactualizado, Archivado y Rechazado.

- Un producto aprobado no se publica automáticamente.
- Un producto publicado puede pausarse temporalmente.
- Las transiciones permitidas se documentan como máquina de estados en la Fase 0.

## 9.2. Publicación selectiva

Se importan miles de productos, pero no todos se publican. Incluir: selección individual y masiva, aprobación, publicación, pausa, archivo, colecciones, campañas, destacados, más vendidos, recomendados y promociones.

Permitir seleccionar por margen, disponibilidad, potencial de venta, categoría y proveedor.

---

# 10. GESTIÓN DE IMÁGENES Y CONTENIDO

Permitir: cargar imágenes; extraer imágenes de catálogos cuando esté autorizado; varias imágenes por producto; imagen principal; ordenar; optimizar tamaño; miniaturas; conversión de formatos; detección de imágenes repetidas; fotografías por variante.

La IA podrá proponer descripciones, títulos y atributos **[Fase 3]**. No se publica contenido automáticamente sin aprobación.

---

# 11. DISPONIBILIDAD E INVENTARIOS

Distinguir claramente: inventario propio, disponibilidad reportada por el proveedor, disponibilidad confirmada, cantidad reservada y cantidad disponible para vender.

Estados de disponibilidad: Reportada disponible, Pendiente de confirmar, Confirmada, Reservada, Agotada, Desactualizada.

**Una disponibilidad reportada no es una reserva ni garantiza existencia.** Debe definirse cuánto tiempo sin actualizar convierte una disponibilidad en "Desactualizada" **[Decisión D-10]**.

Movimientos de inventario: entradas, salidas, ajustes, reservas, cancelaciones y devoluciones, con historial, responsable, fecha y evidencia.

Usar transacciones y control de concurrencia para evitar vender más que las existencias confirmadas.

Si IComez tendrá bodega propia (y con ella ubicaciones, recepción y conteos): **[Decisión D-04]**.

---

# 12. PRECIOS, COSTOS Y RENTABILIDAD

Motor de precios que calcule por producto:

- **Costos fijos por unidad:** costo del proveedor, transporte desde el proveedor, recogida, empaque, entrega (o entrega subsidiada), costos operativos asignados, riesgo estimado.
- **Costos proporcionales al precio de venta:** comisión de la pasarela, comisión del vendedor, otros porcentajes sobre la venta.
- **Impuestos aplicables** [Decisión D-06].
- **Descuentos.**
- **Resultados:** costo total, precio sugerido, precio mínimo, utilidad y margen.

## 12.1. Fórmula del precio mínimo

Para un margen objetivo sobre el precio de venta, cuando **todos** los costos son fijos:

```
Precio mínimo = Costo total / (1 − margen objetivo)
```

Ejemplo: costo total $105.000, margen 25 % → precio mínimo $140.000.

Cuando hay costos que son un porcentaje del precio de venta (pasarela, comisión del vendedor), la fórmula anterior subestima el precio porque esos costos crecen con el precio. La fórmula correcta es:

```
Precio mínimo = Costos fijos / (1 − margen objetivo − % pasarela − % comisión − otros %)
```

Ejemplo: costos fijos $105.000, margen 25 %, pasarela 3 %, comisión 5 % → 105.000 / 0,67 = **$156.716**. Con la fórmula simple ($140.000) el margen real quedaría en 17 %.

- Validar que la suma de porcentajes sea menor que 100 %.
- Las comisiones de pasarela con componente fijo más porcentaje se modelan sumando el fijo a los costos fijos.
- Definir regla de redondeo del precio final (por ejemplo, a $100 o $900) **[Decisión D-06]**.
- No confundir margen con recargo sobre el costo.

## 12.2. Listas de precios

Precio público, de vendedor, mayorista, por volumen, promocional, especial y por cliente o segmento.

- Los costos de proveedores **nunca** son visibles para vendedores o clientes sin autorización expresa.
- Vigencia, historial y autorización de cambios de precio.

---

# 13. COMPRAS Y ABASTECIMIENTO

Módulo de órdenes de compra que permita: crear orden, seleccionar proveedor, asociar productos, definir cantidades, registrar costos, aplicar condiciones comerciales, definir fecha, seleccionar método de recogida, registrar pagos y anticipos, adjuntar soportes, confirmar disponibilidad, recibir productos, registrar diferencias y cancelar o modificar con auditoría.

- Un pedido de cliente puede originar varias órdenes de compra.
- Una orden de compra puede agrupar productos de varios pedidos del mismo proveedor.
- No asumir que un pedido corresponde a un único proveedor.

---

# 14. CLIENTES Y CRM

Cada cliente tiene: identificación (cuando sea necesaria), nombre, teléfono, correo, direcciones, ciudad, historial de pedidos, compras, pagos, devoluciones, garantías, preferencias, vendedor asociado, comunicaciones y consentimientos.

Funcionalidades: registro, segmentación, historial comercial, seguimiento, clientes frecuentes, inactivos y potenciales, leads, oportunidades, carritos abandonados, recordatorios, registro de conversaciones, reclamos y solicitudes, campañas asociadas, recomendaciones y productos complementarios.

- Respetar preferencias de contacto y autorizaciones de comunicaciones comerciales (Ley 1581 de 2012).
- Registrar la autorización de tratamiento de datos con fecha, canal y versión de la política aceptada.
- Segmentación y recomendaciones con IA: **[Fase 3]**.

---

# 15. PEDIDOS, VENTAS Y COMERCIO ELECTRÓNICO

Motor central de pedidos. Cada pedido tiene: número único, cliente, vendedor (cuando aplique), canal de venta, productos, cantidades, precios, descuentos, impuestos, costos, dirección, método de entrega, método de pago, estado comercial, estado financiero, estado de abastecimiento, estado logístico e historial.

Canales iniciales: tienda web, WhatsApp, Facebook, Facebook Marketplace, Instagram, otras redes sociales, venta directa, vendedor [Fase 2] y registro administrativo.

**No asumir que todos los canales tienen integración automática.** En la Fase 1, los pedidos de WhatsApp y redes se registran desde el panel administrativo indicando el canal.

## 15.1. Estados independientes

| Dimensión | Estados |
|---|---|
| Comercial | Borrador, Pendiente, Confirmado, En proceso, Completado, Cancelado |
| Financiero | Sin pago, Anticipo recibido, Pago parcial, Pagado, Reembolsado parcial, Reembolsado |
| Abastecimiento | Pendiente de compra, Ordenado, Confirmado, Recibido, Incidencia |
| Logístico | Pendiente de despacho, Preparando, Despachado, En tránsito, En reparto, Entregado, Incidencia, Devuelto |

Los estados cambian mediante reglas autorizadas (máquinas de estado documentadas) y conservan historial.

## 15.2. Pedidos parciales

Soportar: varios proveedores, entregas parciales, despachos múltiples, pagos parciales, productos pendientes, sustituciones autorizadas, cancelaciones parciales y reembolsos parciales.

---

# 16. PAGOS Y PASARELAS

Capa de integración desacoplada para medios de pago (interfaz común con un adaptador por pasarela).

Pasarelas a evaluar: Mercado Pago, Wompi, ePayco y otras disponibles en Colombia. **Para la Fase 1 se integra una sola** [Decisión D-07].

Métodos: transferencia, pasarela, efectivo, contra entrega, anticipo, pago parcial, saldo pendiente y anticipo con saldo contra entrega.

Registrar: transacción, valor, fecha, método, referencia, estado, evidencia, cliente, pedido, reembolso y conciliación.

- Webhooks verificados, idempotencia y prevención de pagos duplicados.
- No almacenar datos sensibles de tarjetas.
- No marcar un pedido como pagado porque el usuario regresó a la página de confirmación: la confirmación debe venir de una fuente de pago validada.
- Las transferencias y pagos en efectivo requieren registro manual con evidencia y aprobación de un rol autorizado.

---

# 17. LOGÍSTICA, DESPACHOS Y GENERACIÓN DE GUÍAS

Módulo obligatorio desde la primera versión comercial.

Modalidades:

- Recogida en proveedor.
- Entrega por el proveedor.
- Entrega local coordinada por IComez.
- Despacho propio con mensajeros de IComez [Decisión D-01].
- Mensajería urbana de terceros.
- Transportadora nacional.
- Recogida por el cliente.

Cada pedido puede tener uno o varios despachos.

## 17.1. Despacho propio [Decisión D-01]

Si se confirma que IComez tendrá mensajeros propios, la Fase 1 debe incluir:

- Rol de mensajero/repartidor con acceso móvil limitado a sus despachos.
- Asignación de despachos a mensajeros y agrupación en rutas.
- Registro de prueba de entrega: fecha, hora, receptor, foto o firma, observaciones.
- Registro de novedades (cliente ausente, dirección errada, rechazo).
- **Recaudo contra entrega en manos del mensajero**: saldo por mensajero, entrega de dinero a caja y conciliación diaria.
- Costo logístico por despacho para el cálculo de rentabilidad.

Si no se confirma, la entrega local se coordina con terceros y estos componentes no se construyen.

## 17.2. Generación de guías

IComez genera una guía interna digital y en PDF imprimible con: número único, código QR, código de barras cuando corresponda, identificador del pedido, remitente, destinatario, teléfono, dirección, ciudad, productos, cantidades, número de paquetes, peso y dimensiones cuando aplique, método de entrega, valor contra entrega, instrucciones, observaciones, fecha y responsable.

Permitir: descargar PDF, imprimir, compartir digitalmente, consultar, reimprimir con control y registrar novedades.

**La guía interna no es una guía oficial de transportadora** ni se presenta como tal. Con integración autorizada, permitir generar o recuperar la guía oficial.

## 17.3. Seguimiento

Página pública de seguimiento mediante enlace seguro o código. Hitos reales: pedido confirmado, preparación, compra al proveedor, recogida, despacho, en tránsito, en reparto, entrega, novedad y devolución.

- No simular porcentajes ni estados basados en tiempo transcurrido.
- Cada evento guarda fecha, responsable, fuente y evidencia cuando corresponda.
- No exponer costos, proveedores ni datos personales completos en la página pública.

---

# 18. DEVOLUCIONES, GARANTÍAS Y RECLAMACIONES

Módulo de casos para: devolución, cambio, garantía, producto defectuoso, pedido incompleto, entrega fallida, reembolso, reclamación y disputa.

Cada caso tiene: número, cliente, pedido, producto, motivo, descripción, evidencias, responsable, fechas, estado, resolución, costos y reembolso asociado.

- Políticas configurables por producto, proveedor y canal, respetando el Estatuto del Consumidor (Ley 1480 de 2011), incluidos derecho de retracto y reversión del pago cuando correspondan.
- Las devoluciones pueden afectar inventario, pagos y comisiones.
- La IA puede clasificar y recomendar resoluciones **[Fase 3]**, pero no aprobar reembolsos ni decisiones económicas.

---

# 19. RED DE VENDEDORES Y COMISIONES [Fase 2]

Portal para vendedores autorizados que comercializan sin mantener inventario. Cada vendedor tiene: código único, perfil, contactos, estado, enlace personal, catálogo autorizado, clientes, pedidos, ventas, comisiones, liquidaciones e historial.

Los vendedores solo acceden a la información que corresponde a su función.

## 19.1. Modalidades de venta

- **Modalidad A — por comisión:** el vendedor consigue al cliente; IComez cobra, compra y entrega; luego liquida la comisión.
- **Modalidad B — vendedor autorizado que recauda:** el vendedor recibe el dinero y paga a IComez el valor mayorista o acordado, conservando la diferencia según las reglas autorizadas. Requiere controles de autorización, límites, saldos y conciliación.

## 19.2. Comisiones

Controlar: comisión generada, pendiente, aprobada y pagada; devoluciones que afectan la comisión; saldos; liquidaciones y comprobantes.

- No liquidar comisiones sobre ventas que no cumplan las condiciones.
- No exponer costos de proveedores.
- Las reglas de cálculo de comisiones, periodos de liquidación y plazos de retención por devoluciones se definen al iniciar la Fase 2.

**Preparación en Fase 1:** el pedido ya guarda el campo de vendedor y el canal, para no migrar datos después.

---

# 20. MARKETING Y REDES SOCIALES

Centro de marketing para: seleccionar productos, generar títulos y descripciones, generar imágenes comerciales, proponer videos, crear publicaciones, generar hashtags, diseñar campañas, asociar productos, registrar canales, programar publicaciones cuando esté permitido, medir resultados y relacionar campañas con ventas.

Canales a evaluar: Facebook, Instagram, WhatsApp Business, TikTok y otros que aporten valor.

- Usar APIs oficiales y respetar permisos, políticas y límites de cada plataforma.
- Sin integración autorizada, generar contenido y enlaces listos para compartir manualmente.
- No automatizar interacciones por métodos no autorizados.
- Registrar campañas, resultados, costos y conversiones.

Fase: registro de campañas y enlaces con parámetros de seguimiento en Fase 1; generación de contenido con IA y publicación automatizada en Fase 3.

---

# 21. INTELIGENCIA ARTIFICIAL Y AUTOMATIZACIÓN [Fase 3, salvo indicación]

La IA es una capacidad transversal, no solo un chatbot.

## 21.1. Agentes y servicios especializados

Evaluar agentes para: importación de catálogos, clasificación, homologación, análisis de proveedores, compras, precios, marketing, CRM, atención al cliente, seguimiento de pedidos, logística, finanzas, analítica y alertas operativas.

No crear agentes por moda: cada uno debe resolver un proceso concreto.

## 21.2. Inteligencia de abastecimiento

Comparar proveedores por costo, disponibilidad, transporte, tiempo, condiciones de pago, garantía, calidad, historial y riesgo. Recomendar la alternativa más conveniente, no necesariamente la más barata.

## 21.3. Inteligencia comercial

Analizar productos con mayor demanda, márgenes, categorías, tendencias, productos sin rotación, oportunidades, temporadas, ventas por canal y desempeño de vendedores.

## 21.4. Asistente conversacional

Asistente que responde preguntas operativas y ejecuta consultas autorizadas, por ejemplo:

- ¿Cuáles son los productos más rentables?
- ¿Qué proveedor ofrece el menor costo total?
- ¿Qué pedidos están pendientes?
- ¿Cuáles son los despachos atrasados?
- ¿Qué productos cambiaron de precio?
- ¿Cuánto debemos a los proveedores?
- ¿Qué vendedores tienen liquidaciones pendientes?

Usa datos reales y respeta los permisos del usuario que pregunta.

## 21.5. Control de IA

Toda acción relevante registra: usuario, modelo, fecha, entrada, resultado, confianza (cuando aplique), acción sugerida, aprobación y resultado final.

Aprobación humana obligatoria para: publicar productos, cambios críticos de precio, confirmar inventario, compras, reembolsos, pagos, liquidaciones, cambios de permisos y eliminación de información.

- Capa de IA que permita cambiar de proveedor de modelos y combinar modelos locales y servicios externos según costo, privacidad y rendimiento.
- No prometer IA gratuita: evaluar consumo, hardware, mantenimiento, almacenamiento y operación.

---

# 22. FINANZAS, CARTERA Y RENTABILIDAD

Módulo financiero operativo que controle: ventas, dinero recibido, anticipos, saldos pendientes, cuentas por cobrar, compras, cuentas por pagar, pagos a proveedores, comisiones, liquidaciones, devoluciones, reembolsos, gastos, costos logísticos, caja y rentabilidad.

- Separar dinero recibido de utilidad real.
- No confundir ventas con ingresos disponibles ni margen estimado con utilidad neta.
- Cada movimiento se relaciona con su origen y tiene evidencia cuando corresponda.
- Reportes de rentabilidad por producto, pedido, proveedor y vendedor.

Conciliación entre: pedidos, pagos, pasarelas, bancos, compras, proveedores, vendedores, mensajeros (si D-01 se confirma) y reembolsos.

## 22.1. Facturación electrónica y obligaciones tributarias [Decisión D-05]

Diseñar el módulo para integrar contabilidad y facturación electrónica DIAN.

**Antes de iniciar la Fase 1** debe confirmarse con el contador si la empresa estará obligada a facturar electrónicamente desde la primera venta. Si lo está, la integración con un proveedor tecnológico de facturación pasa a ser parte de la Fase 1, no una integración futura.

No afirmar cumplimiento tributario solo por generar documentos PDF.

---

# 23. REPORTES Y DASHBOARD EJECUTIVO

Panel de control con información confiable. Indicadores: ventas diarias, semanales y mensuales; utilidad; margen; pedidos y pedidos pendientes; productos más vendidos, más rentables y sin rotación; categorías; proveedores; costos; inventario; disponibilidad; compras; cuentas por pagar y por cobrar; comisiones; liquidaciones; entregas; devoluciones; campañas; vendedores.

Filtros por fechas, categoría, proveedor, canal, vendedor y producto.

Cada indicador tiene una regla de cálculo documentada y datos verificables.

Fase 1: reportes básicos de ventas, pedidos, margen, compras, cuentas por pagar y por cobrar, entregas y devoluciones. El resto se incorpora con su módulo.

---

# 24. INTEGRACIONES Y API

API REST documentada (OpenAPI), con versionado, validación, autenticación, permisos y límites.

Adaptadores para: pasarelas de pago, transportadoras, WhatsApp Business, Facebook e Instagram, TikTok, correo, SMS, almacenamiento, facturación electrónica y sistemas contables.

No acoplar el núcleo de negocio a un proveedor externo.

Toda integración tiene: configuración, credenciales seguras, estado, registro de errores, reintentos, webhooks, idempotencia, monitoreo y pruebas.

---

# 25. SEGURIDAD, PRIVACIDAD Y CUMPLIMIENTO EN COLOMBIA

Seguridad desde el diseño. Considerar:

- Ley 1581 de 2012 y sus normas reglamentarias de protección de datos.
- Estatuto del Consumidor (Ley 1480 de 2011).
- Reglas de comercio electrónico.
- Derecho de retracto y reversión de pagos cuando correspondan.
- Normativa tributaria y de facturación electrónica.
- Requisitos de publicidad y comunicaciones comerciales.

La aplicabilidad concreta se valida con asesoría jurídica y contable actualizada.

## 25.1. Seguridad técnica

Referencia: OWASP ASVS 5.0. Implementar: HTTPS, autenticación segura, MFA, RBAC, protección CSRF, XSS y SQL Injection, rate limiting, validación de archivos, control de sesiones, gestión segura de secretos, auditoría, backups, pruebas de restauración, registro de eventos, monitoreo y gestión de vulnerabilidades.

- No almacenar números completos de tarjetas ni credenciales sensibles de terceros sin cifrado.
- No guardar secretos en repositorios.
- Protección contra abuso de endpoints y automatizaciones.

---

# 26. RENDIMIENTO Y ESCALABILIDAD

Crecer sin sobredimensionar la infraestructura inicial. Implementar: índices apropiados, consultas optimizadas, paginación, caché controlada, procesos asíncronos, colas, separación de tareas pesadas, CDN, optimización de imágenes, monitoreo, logs, métricas, trazabilidad, pruebas de carga y recuperación ante fallos.

- No cachear indiscriminadamente precios, disponibilidad, saldos ni estados financieros.
- Invalidación de caché confiable.
- Diseñar para escalar horizontalmente cuando sea necesario.
- No diseñar para millones de operaciones desde el primer día: fijar metas de rendimiento y capacidad por fase a partir de los volúmenes esperados **[Decisión D-09]**.

---

# 27. INFRAESTRUCTURA, DESPLIEGUE Y DEVOPS

Ambientes separados: desarrollo, pruebas y producción.

Usar: Git, repositorio remoto, ramas controladas, pull requests, revisiones, integración continua, pruebas automatizadas, migraciones controladas y despliegues reproducibles.

Preparar: Docker cuando aporte valor, configuración por ambiente, variables de entorno, backups automatizados, monitoreo, alertas, logs, plan de recuperación y procedimiento de rollback.

- No ejecutar migraciones destructivas en producción sin respaldo y plan de recuperación.
- Documentar despliegue y mantenimiento para que otro desarrollador pueda operar el sistema.
- El tamaño del equipo, el presupuesto mensual de infraestructura y el proveedor de hosting condicionan estas decisiones **[Decisión D-13]**.

---

# 28. CALIDAD, PRUEBAS Y CRITERIOS DE ACEPTACIÓN

Cada módulo tiene: requisitos funcionales y no funcionales, flujos, reglas, permisos, estados, validaciones, escenarios de error, pruebas, documentación y criterios de aceptación.

Tipos de pruebas: unitarias, integración, API, interfaz, seguridad, rendimiento, concurrencia, regresión y aceptación de usuario.

Probar especialmente: pagos duplicados, pedidos con varios proveedores, entregas parciales, disponibilidad desactualizada, reservas simultáneas, cambios de precio, cálculo de precios con costos porcentuales, liquidaciones, devoluciones, reembolsos, fallas de integraciones y reintentos de procesos.

**Un módulo no está terminado porque visualmente funcione.** Debe superar sus criterios de aceptación y tener evidencia de pruebas.

---

# 29. MODELO DE DATOS Y DOCUMENTACIÓN

Antes de construir los módulos, elaborar: diagrama entidad-relación, diccionario de datos, catálogo de entidades, reglas de integridad, relaciones, índices, estados, auditoría, contratos de API, diagramas de procesos, matriz de permisos y decisiones arquitectónicas (ADR).

## 29.1. Entidades previstas

Usuarios, roles, permisos; clientes; proveedores y contactos; productos, categorías, subcategorías, atributos, variantes e imágenes; ofertas de proveedores; importaciones; historial de precios; disponibilidad; inventarios y movimientos; listas de precios; compras y órdenes de compra; pedidos y detalles de pedidos; pagos y reembolsos; despachos, guías y eventos logísticos; mensajeros y rutas (si D-01); vendedores, comisiones y liquidaciones [Fase 2]; casos de garantía y devoluciones; campañas; mensajes; automatizaciones; auditoría.

No crear todas las tablas sin análisis. El modelo definitivo responde a las reglas de negocio y evita duplicidades. Las entidades de fases futuras se diseñan conceptualmente, pero sus tablas se crean en su fase.

## 29.2. Identificadores

Separar el **ID técnico** (clave primaria: `bigint` o UUID/ULID, a decidir en Fase 0) del **código visible** para personas.

Formatos propuestos de códigos visibles **[Propuesta]**:

| Entidad | Formato | Ejemplo |
|---|---|---|
| Proveedor | `PROV-` + 5 dígitos | PROV-00001 |
| Producto maestro | `PROD-` + 6 dígitos | PROD-000125 |
| Oferta | `OFE-` + 6 dígitos | OFE-000381 |
| Cliente | `CLI-` + 6 dígitos | CLI-000042 |
| Pedido | `PED-` + año + 6 dígitos | PED-2026-000123 |
| Orden de compra | `OC-` + año + 6 dígitos | OC-2026-000045 |
| Despacho / guía | `GUI-` + año + 6 dígitos | GUI-2026-000310 |
| Caso | `CAS-` + año + 5 dígitos | CAS-2026-00012 |
| Vendedor [Fase 2] | `VEN-` + 4 dígitos | VEN-0007 |

Los códigos se generan con secuencias seguras ante concurrencia, nunca con "último + 1" leído en la aplicación.

## 29.3. Preparación multi-tenant [Decisión D-02]

Las fases 5 y 6 implican varios comercios. Decidir en Fase 0:

- **Opción A:** incluir desde el inicio una entidad `organización/comercio` y su clave en las tablas de negocio, con IComez como única organización en las fases 1 a 4.
- **Opción B:** no incluirla y migrar al llegar a la Fase 5.

La opción A cuesta poco al comienzo y evita una migración grande después.

---

# 30. FASES DE DESARROLLO

El desarrollo es progresivo. **Cada fase tiene criterios de aceptación y requiere aprobación antes de iniciar la siguiente.**

## FASE 0 — Descubrimiento y diseño técnico

Entregables: documento de requisitos; arquitectura; diagrama de módulos; modelo de datos inicial; flujos; matriz de roles; diseño UX/UI; decisiones tecnológicas (ADR); resolución de las decisiones pendientes de la sección 36; plan de infraestructura; roadmap; estimación de esfuerzo.

No avanzar a programación masiva sin aprobar esta fase.

## FASE 1 — MVP comercial operativo

Objetivo: **vender, comprar, cobrar, coordinar y entregar productos de manera real.** Se divide en tres entregas, cada una utilizable y aprobada por separado:

### Fase 1A — Operación interna y catálogo

Autenticación; usuarios; roles y permisos; proveedores; importación de catálogos (manual, XLSX, CSV); productos maestros; variantes; ofertas de proveedores; categorías; imágenes; disponibilidad; motor de precios y listas de precios; publicación selectiva; auditoría.

### Fase 1B — Venta y cobro

Clientes y CRM básico; tienda pública; carrito; checkout; pedidos (incluidos los registrados desde WhatsApp y redes); pagos con una pasarela y pagos manuales; compras y órdenes de compra; facturación electrónica si D-05 lo exige.

### Fase 1C — Entrega y posventa

Despachos; despacho propio con mensajeros si D-01 lo confirma; guías internas; seguimiento público; devoluciones, garantías y casos; finanzas operativas básicas; reportes básicos; dashboard; importación de PDF con texto [Propuesta].

## FASE 2 — Red de vendedores

Registro de vendedores; aprobación; catálogo autorizado; enlaces personales; atribución de ventas; modalidades A y B; comisiones; recaudos; saldos; límites; liquidaciones; portal de vendedores; reportes.

## FASE 3 — Automatización e IA avanzada

Servicio de IA (FastAPI); importación por OCR, imágenes y WhatsApp; homologación inteligente; comparación de proveedores; recomendaciones de precios; alertas; generación de contenido; segmentación y recomendaciones del CRM; asistente administrativo; automatización de seguimiento; analítica inteligente; n8n si se aprueba.

## FASE 4 — Portal de proveedores

Acceso de proveedores; gestión de catálogos; actualización de precios y disponibilidad; confirmación de pedidos; órdenes de compra; condiciones comerciales; reportes.

## FASE 5 — Tiendas independientes

Comercios; catálogos independientes; personalización; dominios; precios; administradores; usuarios; reportes por comercio.

## FASE 6 — Marketplace completo

Publicaciones multivendedor; tiendas; comisiones; pagos distribuidos; liquidaciones; reputación; calificaciones; disputas; moderación; reglas de marketplace; administración de múltiples comercios.

---

# 31. METODOLOGÍA OBLIGATORIA DE TRABAJO CON IA DE DESARROLLO

La IA trabaja como un ingeniero responsable del proyecto.

## 31.1. Antes de programar

Revisar el repositorio (si existe; si el proyecto es nuevo, proponer la estructura inicial [Decisión D-14]); identificar tecnologías y versiones; revisar estructura; identificar funcionalidades existentes; detectar problemas; elaborar propuesta; identificar dependencias; solicitar aprobación de decisiones importantes.

## 31.2. Durante el desarrollo

Trabajar por módulos; respetar la arquitectura; crear componentes reutilizables; mantener convenciones; documentar cambios; escribir pruebas; validar permisos; verificar integridad de datos; revisar errores; no duplicar funcionalidades.

## 31.3. Al terminar cada módulo

Entregar: qué se desarrolló; archivos creados; archivos modificados; tablas agregadas o modificadas; rutas o endpoints; permisos configurados; pruebas ejecutadas y sus resultados; pendientes; cómo probar la funcionalidad; dependencias requeridas.

No afirmar que una tarea está completa si no fue ejecutada y verificada.

## 31.4. Gestión de cambios

Antes de modificar una funcionalidad existente: analizar dependencias, identificar efectos secundarios, verificar datos existentes, crear respaldo cuando corresponda, definir plan de migración y ejecutar pruebas de regresión.

No eliminar ni reemplazar código funcional sin justificación y autorización.

---

# 32. EXPERIENCIA COMERCIAL Y DIFERENCIACIÓN

IComez compite por eficiencia operativa, confianza, rentabilidad y facilidad de uso. Ventajas competitivas: consolidación inteligente de proveedores; comparación de costos reales; importación rápida de catálogos; publicación selectiva; control de márgenes; gestión centralizada de pedidos; operación con inventario reducido; red de vendedores; seguimiento de entregas; guías de despacho; IA aplicada a decisiones comerciales; información financiera confiable; automatización de tareas.

No construir funciones solo porque otros marketplaces las tienen. Cada funcionalidad resuelve un problema real y aporta valor medible.

---

# 33. REGLAS DE NEGOCIO QUE NO SE PUEDEN IGNORAR

1. IComez empieza como comercializadora multimarca, no como marketplace abierto.
2. Se evitan compras masivas de inventario al inicio.
3. Un producto maestro puede tener ofertas de varios proveedores.
4. Una oferta de proveedor no es necesariamente inventario propio.
5. Una disponibilidad reportada no es una reserva confirmada.
6. Un catálogo importado no se publica automáticamente: se importa mucho y se publica selectivamente.
7. Un pedido puede contener productos de diferentes proveedores.
8. Un pedido puede tener varias compras, varios despachos y varios pagos.
9. Una entrega puede ser parcial.
10. Un vendedor puede operar bajo diferentes modalidades autorizadas.
11. Una comisión no equivale a dinero recibido.
12. El dinero recibido no equivale a utilidad.
13. La rentabilidad se calcula con todos los costos, incluidos los proporcionales al precio (pasarela, comisiones).
14. Una guía interna no equivale a una guía oficial de transportadora.
15. Una recomendación de IA no equivale a una autorización.
16. Las operaciones financieras deben ser auditables.
17. Los costos de proveedores y condiciones confidenciales no se exponen a compradores o vendedores no autorizados.
18. Los estados comercial, financiero, de abastecimiento y logístico son independientes.
19. Las devoluciones pueden afectar inventarios, pagos y comisiones.
20. Las integraciones externas pueden fallar y deben permitir recuperación controlada.
21. Los cambios críticos conservan historial.
22. Se construye por etapas, con tecnologías mantenibles y sin complejidad innecesaria.

---

# 34. PRIMERA ACTIVIDAD QUE DEBES REALIZAR (FASE 0)

No comiences programando módulos. Primero analiza este documento y entrega, **para el alcance de la Fase 1** (las fases posteriores solo a nivel conceptual, para no bloquear la evolución):

**A. Diagnóstico del proyecto:** alcance, objetivos, usuarios, procesos, riesgos, dependencias, funcionalidades obligatorias y futuras.

**B. Arquitectura técnica:** diagrama general, tecnologías, módulos, comunicación, base de datos, infraestructura y seguridad.

**C. Modelo de datos:** entidades, relaciones, identificadores, estados, restricciones e índices.

**D. Especificación funcional por módulo de la Fase 1:** objetivo, funcionalidades, pantallas, flujos, campos, validaciones, permisos, estados, reglas, errores y criterios de aceptación.

**E. Diseño UX/UI:** sistema visual, navegación, diseño responsive, experiencias por tipo de usuario y prototipos de las pantallas principales de la Fase 1.

**F. Plan de implementación:** fases 1A, 1B y 1C con prioridades, dependencias, entregables, pruebas y criterios de finalización.

**G. Riesgos y decisiones pendientes:** revisa la sección 36, propone alternativas para cada decisión abierta y agrega las que detectes.

Entrega los resultados por partes (un bloque por letra) y espera aprobación entre bloques cuando una decisión condicione lo siguiente. **No inventes respuestas para llenar vacíos.**

---

# 35. CRITERIO FINAL DE ÉXITO

IComez será exitosa cuando pueda: recibir catálogos de múltiples proveedores; interpretar y organizar la información; evitar duplicidades; comparar ofertas; calcular rentabilidad real; seleccionar productos para publicar; vender por diferentes canales; gestionar clientes; procesar pedidos; coordinar compras; controlar pagos y saldos; gestionar vendedores; liquidar comisiones; generar guías; hacer seguimiento de entregas; gestionar devoluciones y garantías; obtener información financiera confiable; automatizar procesos; apoyar decisiones con IA; y crecer hacia un marketplace sin reconstruir su núcleo tecnológico.

La prioridad es validar primero una operación comercial real: incorporar proveedores, procesar catálogos, seleccionar productos rentables, vender, comprar, entregar y medir resultados. Sobre esa base se construyen la red de vendedores, la automatización avanzada, el portal de proveedores y el marketplace.

**La meta no es desarrollar la mayor cantidad de funcionalidades, sino una plataforma comercial confiable, rentable, mantenible y preparada para crecer.**

Actúa con criterio profesional, pensamiento crítico y responsabilidad técnica. Si detectas una oportunidad de mejora, comunícala antes de implementarla.

---

# 36. REGISTRO DE DECISIONES

Decisiones que deben resolverse antes de desarrollar lo que dependa de ellas. Cuando se aprueben, se cambia el estado, se registra la respuesta y se crea el ADR correspondiente.

| ID | Decisión | Afecta a | Necesaria antes de | Estado | Respuesta |
|---|---|---|---|---|---|
| D-01 | ¿"Despacho propio" significa mensajeros de IComez o solo coordinación con terceros? | Roles, logística, recaudo, conciliación | Fase 1C (modelo de datos en Fase 0) | Pendiente | |
| D-02 | ¿Se incluye la entidad organización/comercio (multi-tenant) desde el inicio? | Todo el modelo de datos | Fase 0 | Pendiente | |
| D-03 | Tecnología de la tienda pública: Livewire/Blade o Next.js | Arquitectura, despliegue | Fase 1B (decidir en Fase 0) | Pendiente | |
| D-03b | ¿La oferta del proveedor se asocia al producto maestro o a la variante (SKU)? | Catálogo, inventario, precios, pedidos | Fase 0 | Pendiente | |
| D-04 | ¿IComez tendrá bodega propia? ¿Con ubicaciones? | Inventario, recepción | Fase 1A | Pendiente | |
| D-05 | ¿Obligación de facturación electrónica DIAN desde la primera venta? ¿Régimen tributario? ¿Proveedor tecnológico? | Finanzas, pedidos, alcance Fase 1 | Fase 1B (confirmar con contador) | Pendiente | |
| D-06 | Manejo del IVA (tarifas por producto, excluidos/exentos, precios con IVA incluido) y redondeo de precios | Precios, pedidos, facturación | Fase 1A | Pendiente | |
| D-07 | Pasarela de pago para la Fase 1 | Pagos | Fase 1B | Pendiente | |
| D-08 | Moneda: ¿solo COP en Fase 1? ¿Proveedores en otra moneda? | Precios, importación | Fase 1A | Pendiente | |
| D-09 | Volúmenes esperados por fase: proveedores, productos importados y publicados, pedidos/día, usuarios internos | Rendimiento, infraestructura | Fase 0 | Pendiente | |
| D-10 | Tiempo sin actualizar tras el cual una disponibilidad reportada pasa a "Desactualizada" | Inventario, publicación | Fase 1A | Pendiente | |
| D-11 | ¿Se contratará WhatsApp Business Platform (API oficial)? Costo y proveedor | Importación, CRM, notificaciones | Fase 3 (notificaciones: Fase 1C) | Pendiente | |
| D-12 | Idioma del código y convenciones | Todo el código | Fase 0 | Pendiente | |
| D-13 | Equipo de desarrollo, presupuesto mensual de infraestructura y hosting | DevOps, alcance de herramientas | Fase 0 | Pendiente | |
| D-14 | ¿Proyecto nuevo o existe un repositorio previo? | Metodología | Fase 0 | Pendiente | |
| D-15 | División de formatos de importación por fase (sección 8.1) | Importación, alcance Fase 1 | Fase 0 | Pendiente | |
| D-16 | Políticas de devolución y garantía por defecto (plazos, quién asume costos) | Casos, finanzas | Fase 1C | Pendiente | |
| D-17 | Cobertura de entrega en Fase 1: municipios incluidos y tarifas de envío | Checkout, logística, precios | Fase 1B | Pendiente | |

---

**IComez: Comercio inteligente. Conectamos oportunidades.**

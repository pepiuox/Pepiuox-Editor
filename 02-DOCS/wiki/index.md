# Knowledge Base Index

Este wiki es la memoria del proyecto: la constitución, el registro de decisiones y una ficha por
cada cambio. Se lee de arriba abajo y en quince minutos alguien nuevo sabe qué se decidió y por qué.

**Orden de lectura:** empieza por los tres documentos de la primera tabla, en ese orden. Después, la
ficha del cambio que vayas a tocar.

> **Qué no es este wiki.** El skill `harness` describe un motor de conocimiento OKF (temas con
> artículos, `log.md`, `gaps.md`, `scores.json` y vistas `.base`). Aquí eso no está montado: lo que
> hay es la estructura de SDD y FTD. Por eso el índice no lleva columna `Score` (no hay pase de
> mantenimiento que la calcule) ni hay ficheros OKF. Si algún día se monta el motor, se añade sin
> tocar esto.

## Empezar por aquí

| Documento | Qué es | Actualizado |
|-----------|--------|-------------|
| [`harness/user-profile.md`](harness/user-profile.md) | Quién es el dueño, su nivel técnico y el objetivo del proyecto. Es personal y no se confirma en git. | — |
| [`sdd/constitution.md`](sdd/constitution.md) | Las reglas del proyecto (26 principios), la definición de «terminado» y la tabla de deuda abierta. Es la autoridad. | 2026-10-17 |
| [`harness/decisions.md`](harness/decisions.md) | Registro solo-añadir: qué se decidió, qué opciones había y por qué se eligió. | 2026-10-17 |

## sdd — la autoridad

La constitución. Si algo la contradice, lo que sobra es lo otro, no el principio.

| Documento | Qué es | Actualizado |
|-----------|--------|-------------|
| [`sdd/constitution.md`](sdd/constitution.md) | 26 principios, la definición de «terminado» y las deudas numeradas (cerradas y abiertas). | 2026-10-17 |

## harness — cómo funciona el arnés y por qué

| Documento | Qué es | Actualizado |
|-----------|--------|-------------|
| [`harness/installation-plan.md`](harness/installation-plan.md) | El plan aceptado al instalar el arnés: agentes, skills y capacidades elegidos, con el motivo de cada uno. | 2026-10-16 |
| [`harness/decisions.md`](harness/decisions.md) | El registro de decisiones, en orden inverso. | 2026-10-17 |
| [`harness/user-profile.md`](harness/user-profile.md) | El perfil del dueño. Personal; excluido de git. | — |

## ftd — una ficha por cambio

Cada ficha cuenta el mismo cambio: intención, alcance, lista de comprobación y la evidencia medida,
con lo que quedó sin cubrir dicho en voz alta. De la más nueva a la más vieja.

| Documento | Qué es | Actualizado |
|-----------|--------|-------------|
| [`ftd/arranque-servicios-y-clave-de-cifrado.md`](ftd/arranque-servicios-y-clave-de-cifrado.md) | El contenedor registra lo que dice registrar: `Security` se construía sin su `Database`, y con él caía `FileManagerService`; `UserService` no existía como clase. Y la clave de cifrado dejaba de ser efímera: `APP_KEY` o error explícito, con `verifySignature()` que por fin puede validar. De 3 servicios nulos a 0. | 2026-11-13 |
| [`ftd/adaptabilidad-movil-tablet-admin.md`](ftd/adaptabilidad-movil-tablet-admin.md) | El panel usable en móvil y tablet, medido en navegador a 375/768/834/1280 px: los 16 botones de acción pasan de 0 a 16 alcanzables, el hueco de 280 px en tablet desaparece, un solo manejador para el menú, el telón vuelve entre 769 y 991 px y el filtro activo pasa de 1.02:1 a 6.49:1 de contraste. 26 tablas envueltas en 18 vistas. | 2026-11-13 |
| [`ftd/layout-publico-css-js-php.md`](ftd/layout-publico-css-js-php.md) | El documento público con las piezas en su sitio: CSS en `<head>`, HTML igual, JS al final, PHP bajo `<body>` y ni una etiqueta vacía. El PHP guardado en la página empieza a ejecutarse. Deudas 19 y 20. | 2026-11-02 |
| [`ftd/paquete-de-produccion-y-por-que-no-se-instalaba.md`](ftd/paquete-de-produccion-y-por-que-no-se-instalaba.md) | El paquete de producción se genera con una orden y se lleva el sitio montado. Y el motivo real de que no instalara: `USE` incrustado, `DEFINER` y disparadores envueltos. De 35 tablas a 53. | 2026-11-02 |
| [`ftd/2fa-activacion-descarga-y-copiado.md`](ftd/2fa-activacion-descarga-y-copiado.md) | Tres fallos de 2FA: transacción anidada al activar, la descarga que devolvía 302 y el copiado que decía que sí sin copiar. Reproducidos por HTTP y corregidos. | 2026-11-02 |
| [`ftd/sitemap-por-menu-en-uso.md`](ftd/sitemap-por-menu-en-uso.md) | El sitemap pasa a generarse desde el panel y a contener solo lo que el menú en uso expone. De 9 URLs a 5, medido. | 2026-10-31 |
| [`ftd/portada-comercial-y-paquete-instalable.md`](ftd/portada-comercial-y-paquete-instalable.md) | Portada comercial editable, paquete de instalación limpia, respaldo verificado por restauración y los hallazgos de seguridad que salieron al documentarlo. | 2026-10-31 |
| [`ftd/inventario-tecnico-plataforma.md`](ftd/inventario-tecnico-plataforma.md) | Inventario verificado: stack real, 27 módulos, contenido editable, portada, residuos muertos y riesgos. | 2026-10-31 |
| [`ftd/rotar-la-contrasena-de-root.md`](ftd/rotar-la-contrasena-de-root.md) | La cuenta `root` de MySQL deja de entrar con `root`; el inventario de lo que eso rompe queda medido. Deuda 13. | 2026-10-17 |
| [`ftd/el-indice-del-wiki.md`](ftd/el-indice-del-wiki.md) | Este índice existe, para que la sesión siguiente sepa por dónde entrar. Deuda 5. | 2026-10-17 |
| [`ftd/retirar-el-tercer-punto-de-entrada.md`](ftd/retirar-el-tercer-punto-de-entrada.md) | `private/index.php` sale de la raíz web: estaba roto y nadie lo usaba. Deuda 10. | 2026-10-17 |
| [`ftd/instalacion-documentada-y-puntos-de-entrada.md`](ftd/instalacion-documentada-y-puntos-de-entrada.md) | La guía de instalación pasa a ser real y los puntos de entrada dejan de mentir. Además: la portada publicaba el árbol de archivos del proyecto. Deudas 3 y 9. | 2026-10-17 |
| [`ftd/instalacion-sin-composer.md`](ftd/instalacion-sin-composer.md) | Composer sale de los requisitos: el proyecto no lo usa. Deuda 6. | 2026-10-17 |
| [`ftd/usuario-de-bd-con-permisos-minimos.md`](ftd/usuario-de-bd-con-permisos-minimos.md) | La aplicación deja de conectarse como superusuario. Deuda 8. | 2026-10-16 |
| [`ftd/rotar-credenciales.md`](ftd/rotar-credenciales.md) | La contraseña filtrada se rota y se verifica en un proceso PHP nuevo. | 2026-10-16 |
| [`ftd/credenciales-y-scripts-fuera-de-la-raiz-web.md`](ftd/credenciales-y-scripts-fuera-de-la-raiz-web.md) | Las credenciales salen de git y los scripts de diagnóstico salen de la raíz web. Deudas 1 y 2. | 2026-10-16 |

## Cómo se mantiene

- Un cambio que altera comportamiento añade o actualiza su ficha en `ftd/` **en el mismo cambio**
  (principio 26), y añade su fila aquí.
- Una decisión con opciones se anota en `harness/decisions.md`, con lo que se descartó y por qué.
- Un hallazgo que contradice un principio se registra como deuda numerada en `sdd/constitution.md`,
  se cierre o no en ese momento.

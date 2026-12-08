---
author: Pepiuox
branch: main
status: done
---
# El contenedor de servicios registra lo que dice registrar

## Intent

Salió a la luz al levantar el panel para revisar el CSS: en **cada petición**,
el log del servidor de desarrollo escupía dos errores.

```
[bootstrap] Security no disponible: Too few arguments to function
            App\Core\Security::__construct(), 0 passed in app/bootstrap.php on line 66
[bootstrap] FileManagerService no disponible: ... argument #4 ($security)
            must be of type App\Core\Security, null given
```

La aplicación respondía porque el contenedor envuelve cada servicio en un
`try/catch` que deja `null` y sigue adelante. Es decir: el diseño absorbió el
fallo, y el fallo llevaba ahí sin que nadie lo viera.

Al medirlo con `checkServicesStatus()` apareció un tercero que **no dejaba ni
rastro en el log**: `userService`.

```
=== DI Container Status ===
  fileManager:         ❌ null
  security:            ❌ null
  userService:         ❌ null
```

**1. `Security` nunca se construía.** `app/bootstrap.php:66` hacía
`new Security()`, pero el constructor es
`__construct(Database $db, ?string $encryptionKey = null)`. `ArgumentCountError`,
capturado, servicio a null. Y como `FileManagerService` exige un `Security` real
en su argumento #4, el gestor de archivos tampoco: el módulo de archivos
funcionaba por un camino de emergencia dentro de `FilesController`, no por el
contenedor.

**2. `UserService` no existe.** El bloque estaba guardado con
`if (class_exists(UserService::class))`: la clase no está en `app/Services/`, así
que la condición era siempre falsa y el servicio quedaba en null sin excepción y
sin log. Nadie lo notaba porque `UsersController` no declara constructor y
trabaja con el modelo `User`: la dependencia era fantasma.

**3. Y el más grave, que no se veía en el log: la clave de cifrado era
efímera.** Si no se le pasaba clave, `Security` se inventaba una con
`generateSecureKey()`. El contenedor crea **una instancia por petición**, así que
la clave cambiaba en cada una:

- `encrypt()` en la petición A producía un texto que `decrypt()` en la petición B
  no podía abrir.
- `hash()`/`verifyHash()` daban `false` siempre al verificar fuera de la petición
  que los creó.
- `verifySignature()` **no podía validar nunca nada**, ni dentro de la misma
  petición: `generateSignature()` firmaba un JSON con `time()` y un nonce
  aleatorio, y la verificación recalculaba otra firma distinta.

Nada de eso rompía hoy porque el único consumidor (`ApiAuthService`) no se
instancia en ningún sitio: es código muerto. Pero es una trampa silenciosa para
quien lo conecte mañana, y en datos cifrados el fallo se descubre cuando ya no se
puede recuperar lo guardado.

Vale la pena porque un contenedor con servicios nulos no falla donde está el
error: falla más tarde, en otra capa, con un mensaje que no señala al culpable.

## Scope

**Dentro:**

- `app/bootstrap.php`:
  - `new Security($db, appConfig()['app_key'])` en el contenedor y en
    `createFallbackFileManager()`, que tenía el mismo `new Security()` sin
    argumentos.
  - `appConfig()`: helper nuevo que memoriza `config/config.php` para no releer
    el `.env` en cada llamada.
  - Se retira el bloque de `UserService` (clase inexistente), su entrada en el
    array de servicios, su `use` y el argumento que se le pasaba a
    `UsersController` —clase sin constructor que lo ignoraba—.

- `app/Core/Security.php`:
  - `$encryptionKey` pasa a `?string` y **no se genera ninguna clave por
    defecto**. `normalizeKey()` valida el formato (64 hexadecimales) al
    construir; `requireKey()` lanza una `RuntimeException` que dice qué
    configurar y cómo generarlo.
  - `encrypt()`, `decrypt()`, `hash()`, `verifyHash()`, `generateSignature()` y
    `verifySignature()` usan esa clave.
  - `generateSignature()` pasa a ser determinista sobre el texto. Si hace falta
    protección contra repetición, la marca de tiempo va dentro de los datos y la
    comprueba quien firma: la clase no puede adivinarla.

- `config/config.php`: `'app_key' => env('APP_KEY')`.

- `01-TOOLS/mysql/.env.example`: documenta `APP_KEY`, con el comando para
  generarla y la advertencia de que cambiarla invalida lo ya cifrado.

- `tests/arranque/check.php` (nuevo): 16 comprobaciones sobre el contenedor y la
  clave, incluida la que cubre el fallo de fondo —cifrar en una instancia y
  descifrar en otra—.

**Fuera, con motivo:**

- `ApiAuthService`. Es el único consumidor de `encrypt()`/`decrypt()` y **no se
  instancia en ningún sitio**. Con la clave estable ya funcionaría, pero
  conectarlo y darle endpoint es una funcionalidad, no una corrección.
- `FilesController::createMockFileManager()`, el «mock» que devuelve un
  `FileManagerService` falso para no reventar. Con el contenedor arreglado ya no
  debería hacer falta, pero retirarlo es un cambio de comportamiento en el
  módulo de archivos: va con su propia ficha.
- Cambiar la rama `catch` del contenedor por un fallo duro. Hoy un servicio nulo
  se registra en el log y la aplicación sigue; convertirlo en excepción haría que
  un fallo de un módulo tumbase el panel entero. Se mantiene el criterio actual,
  con el log como señal.

## Checklist

- [x] Reproducido el fallo: `checkServicesStatus()` con tres servicios en null.
- [x] Confirmado que `App\Services\UserService` no existe y que nadie más lo usa
      (`grep` sobre `app/`, `views/`, `config/`).
- [x] Confirmado que `ApiAuthService` no se referencia en ningún archivo.
- [x] Confirmado que ningún camino vivo llama a `encrypt()`, `decrypt()`,
      `hash()` ni a las firmas: el cambio de comportamiento no afecta a nada en
      ejecución.
- [x] `php -l` en `bootstrap.php`, `Security.php`, `config.php` y el test nuevo.
- [x] Contenedor reconstruido: **12 servicios, 0 nulos, 0 errores en el log**.
- [x] Sin `APP_KEY`: `encrypt()`, `hash()` y firmar lanzan `RuntimeException` que
      nombra `APP_KEY`.
- [x] Con `APP_KEY`: cifrado en el proceso 1 y descifrado en el proceso 2, con
      firma y hash validados en el proceso 2 y firma manipulada rechazada.
- [x] Clave con formato inválido rechazada al construir (`InvalidArgumentException`).
- [x] `tests/arranque/check.php`: 16 comprobaciones, 0 fallos.
- [x] Suites completas del proyecto en verde.
- [x] Servidor levantado otra vez: log sin los dos errores de arranque.

## Evidence

Contenedor antes y después (estado real de `buildServiceContainer()`):

```
ANTES                                DESPUÉS
fileManager:  ❌ null      →         fileManager:  ✅ App\Services\FileManagerService
security:     ❌ null      →         security:     ✅ App\Core\Security
userService:  ❌ null      →         (no se registra: la clase no existe)
```

Cifrado entre dos procesos distintos, con la misma clave:

```
$ php storage/preview/probe-crypto.php emitir
Proceso 1: cifrado y firmado. Clave usada: a147e6b7…

$ php storage/preview/probe-crypto.php verificar     # proceso nuevo
  OK   descifrado en OTRO proceso devuelve el texto original
  OK   la firma del proceso 1 valida aquí
  OK   el hash del proceso 1 valida aquí
  OK   una firma manipulada se rechaza
```

Sin clave configurada:

```
  OK   encrypt  lanza RuntimeException: No hay clave de cifrado configurada.
       Define APP_KEY en 01-TOOLS/mysql/…
  OK   hash     lanza RuntimeException: …
  OK   firmar   lanza RuntimeException: …
```

Suites:

```
tests/arranque/check.php         16 comprobaciones, 0 fallos
tests/public-layout/check.php    36 comprobaciones, 0 fallos
tests/rutas/check.php            23 comprobaciones, 0 fallos
tests/seguridad/check.php        82 comprobaciones, 0 fallos
tests/vendor/check.php           21 comprobaciones, 0 fallos
tests/sitemap/check.php          17 comprobaciones, 0 fallos
tests/footer/check.php           30 comprobaciones, 0 fallos
tests/paneles/menu.php           67 comprobaciones, 0 fallos
```

## Next

1. **Decidir qué se hace con `ApiAuthService` y con el mock de `FilesController`.**
   Los dos son código que existe para tapar huecos que este cambio cierra.
2. **Configurar `APP_KEY` en el despliegue.** En este entorno está vacía y nada
   del flujo normal lo necesita; el día que se use cifrado, el servicio fallará
   con un mensaje claro en vez de corromper datos.
3. **Valorar convertir en excepción el `catch` del contenedor**, ahora que no hay
   ningún servicio nulo: así un registro roto se ve al instante en vez de quedar
   en el log.

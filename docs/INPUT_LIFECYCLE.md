# Construcción, validación y salida de las entradas

El contrato es: Model concentra las reglas; DTO hidrata JSON y produce JSON; FormBody, QueryParams y Headers adaptan sus campos a su representación. El código generado declara propiedades, reglas, nombres y formatos. ApiClient delega la preparación y ejecuta la petición.

| Tipo | Construcción actual | Validación al construir | Salida |
| --- | --- | --- | --- |
| DTO | Objeto JSON decodificado; también admite construcción vacía incremental | Reglas de asignación y comprobaciones de construcción para el objeto recibido | JSON; la salida de petición respeta readOnly |
| FormBody | Argumentos con nombre mediante variádico | Asignación y comprobación de construcción en modo request | Formulario urlencoded |
| QueryParams | Firma tipada generada con argumentos con nombre | Hooks de propiedad y comprobación de construcción en modo request | Query string |
| Headers | Firma tipada generada con argumentos con nombre | Hooks de propiedad y comprobación de construcción en modo request | Mapa PSR-7 de cadenas; también bloque textual mediante __toString |

## Cuándo ocurre cada paso

1. Construir con datos asigna valores y activa las comprobaciones automáticas. Los hooks llaman a Model::assigning(); la comprobación de construcción omite las reglas de propiedad que esos hooks ya comprobaron.
2. Modificar una propiedad con hook comprueba ese nuevo valor inmediatamente. Una asignación que incumple su regla falla antes del envío.
3. Convertir a cadena pide la representación del objeto. Construirlo no genera ni guarda una cadena; modificarlo después se refleja en la siguiente serialización.
4. Ejecutar la operación entrega los objetos al preparador. QueryParams serializa su consulta; Headers produce su mapa; CookieParams produce el valor Cookie; FormBody produce su formulario; DTO produce su JSON de petición. No se llama a validate() ni validateLevel() por enviarlos.
5. El transporte recibe la petición preparada. PSR-7 conserva las comprobaciones de validez HTTP, separadas de las reglas del modelo.

Para headers, PSR-7 recibe un mapa nombre => valor: no se genera un bloque textual para volver a analizarlo. Ambas vistas pertenecen al objeto Headers. La autenticación conserva su precedencia y el mezclado común detecta conflictos de cookies.

Los DTO de esquemas referenciados mantienen su identidad. Si una operación usa ese esquema como formulario o multipart, el codec común aplica el contexto de esa operación a los campos del Model; DTO no incorpora métodos de formulario/multipart ni se duplica el esquema. Multipart conserva streams y no convierte el contenido de ficheros en una cadena completa.

## Constructor con nombres en Model

Todavía no se ha trasladado el constructor público a Model. Hay dos posibilidades:

- Constructor variádico común: menos código generado; las propiedades tipadas y los hooks siguen validando en ejecución. La firma deja de enumerar los argumentos por nombre, tipo y obligatoriedad. DTO necesitaría conservar o adaptar su constructor específico de hidratación: heredar el constructor del padre no sucede cuando el hijo ya declara otro.
- Firmas públicas tipadas y mecanismo común protegido: mantiene autocompletado, tipos de argumentos y omisión explícita, compartiendo la asignación y las comprobaciones. Es la recomendación actual; no introduce hidratación JSON en Model.

La omisión y null son conceptos distintos. Los parámetros opcionales actuales usan Omitted::Value para distinguirlos; una simplificación del constructor debe conservarlo.

## Precisiones sobre la validación actual

Un DTO vacío (`new User()`) admite construcción incremental: no comprueba entonces la presencia de campos requeridos. Sus hooks sí comprueban las reglas de los campos que se asignan. Las reglas globales del objeto se comprueban al construirlo con datos o mediante validación explícita; no se reevaluúan todas en cada asignación. Las listas nativas tienen además la limitación de hooks documentada en el runtime. Por tanto, no debe afirmarse que cualquier estado intermedio de un DTO vacío está completamente validado.

La hidratación de respuestas se ejecuta en el contexto readingResponse: conserva la política existente de confiar en la respuesta de la API y mantiene los límites de tipos de PHP. Las modificaciones posteriores del usuario vuelven a activar los hooks.

## Ejemplo completo de uso

Con los nombres de un SDK generado desde el contrato de ejemplo:

```php
use ExampleSDK\DTOs\User;
use ExampleSDK\Bodies\Form\V1\Customers\Post as CreateCustomerForm;
use ExampleSDK\Params\Query\V1\Users\Post as UsersQuery;
use ExampleSDK\Headers\V1\Users\Post as UsersHeaders;
use ExampleSDK\V1\Users;
use ExampleSDK\V1\Customers;

$user = new User((object) ['name' => 'Ana', 'email' => 'a@b.com']);
// DTO hidrata. Model comprueba las asignaciones y la construcción.

$form = new CreateCustomerForm(email: 'a@b.com', name: 'Ana Lopez');
$query = new UsersQuery(notify: true);
$headers = new UsersHeaders(XRequestId: 'alta-001');
// Los constructores asignan y activan la validación de Model.

$user->name = 'Bea';
// El hook comprueba el nuevo nombre en este momento.

$json = (string) $user;
$formString = (string) $form;       // email=a%40b.com&name=Ana+Lopez
$queryString = (string) $query;     // notify=true
$headerString = (string) $headers;  // X-Request-Id: alta-001
// Aquí se serializa. No se valida otra vez ni se envía nada.

Users::post($user, query: $query, headers: $headers);
// Preparación: JSON de petición + query + mapa de cabeceras. Después se envía.

Customers::post($form);
// Preparación: formulario y su Content-Type. Después se envía.
```

Las cadenas de arriba son instantáneas de ese momento. El objeto no guarda una cadena que pueda quedarse desactualizada. El envío utiliza los valores actuales. La conversión JSON neutral de un DTO y la conversión de petición pueden diferir por readOnly/writeOnly.

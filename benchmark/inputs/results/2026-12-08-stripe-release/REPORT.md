# Primera llamada de Stripe frente a 2.0.0

8 de diciembre de 2026. **La primera llamada del candidato predeterminado tarda 68–85 µs más con OPcache desactivado.** En esta máquina equivale a +2,1–2,5 % sobre la llamada aislada, o +1,6–1,8 % si se suma la construcción del cliente. El aumento se repitió en cuatro series, dos por imagen Docker. Con la caché de ficheros de OPcache CLI, la diferencia osciló entre +4 y +55 µs. Dos de los cuatro intervalos admitieron cero. El arranque del proceso completo hasta el primer resultado y las llamadas posteriores presentan diferencias más pequeñas.

**Conclusión para publicación.** El coste medido de este GET no justifica retrasar la publicación por rendimiento. El perfil sitúa el coste adicional principalmente en el autoload del runtime y aporta evidencia insuficiente para una corrección de producto. Los dos PR siguen abiertos y los SDK que genera C requieren un runtime estable compatible con ^2.1.0. El orden de publicación es runtime primero, seguido de una comprobación de instalación del SDK generado y del generador. La última versión publicada de ambos paquetes al verificar era v2.0.0. [PR del generador #124](https://github.com/sdk-generator/sdk-generator/pull/124), [PR del runtime #64](https://github.com/sdk-generator/sdk-runtime/pull/64), [release del runtime](https://github.com/sdk-generator/sdk-runtime/releases/tag/v2.0.0), [release del generador](https://github.com/sdk-generator/sdk-generator/releases/tag/v2.0.0).

## Revisiones y equivalencia

Las referencias de los dos PR coincidían con las indicadas al comienzo y al cierre. Se compararon cuatro worktrees aislados, a partir de las revisiones de la tabla. El generador v2.0.0 usa su modo predeterminado de inputs combinados y el candidato B usa --legacy-inputs. El candidato C usa su modo predeterminado de inputs separados.

| Variante | Commit generador | Commit runtime |
| --- | --- | --- |
| A · v2.0.0 completo | 2cdc585cf22af13f2a6676d55850406a00bb3e6b | 7627a2a6765a157db30268bb9b471975cf1f198a |
| B · candidato legacy | 1fd6c8fb9e671ff1e21a84da40d3761b79c1b3ee | 5848aa85ef9d65334fbaef53782f66df897e8fa7 |
| C · candidato por defecto | 1fd6c8fb9e671ff1e21a84da40d3761b79c1b3ee | 5848aa85ef9d65334fbaef53782f66df897e8fa7 |

Contrato Stripe completo del commit 6872378a0b0e7db9619f5527300197cf7efccb48, SHA-256 7cff4cc46d0654101a36a3302f7544640f5f73e4f3cad6f264f0e23c19fa1776. Todos usaron PHP 8.4.28 CLI, Composer 2.11.2, el mismo nombre de paquete y namespace y 13 dependencias comunes de ejecución con las mismas versiones y referencias. Los generadores también usaron las mismas dependencias de producción fuera del runtime. Se instalaron los runtimes exactos como paquetes locales de Composer con la versión 2.0.0 para A y el alias de prueba 2.1.0 para B/C. Los composer.json originales de A/B admiten ^2.0.0 y el de C exige ^2.1.0. La necesidad de ese alias local es la única diferencia de resolución de producción que exigió adaptar la instalación. [Manifiesto del entorno](environment.txt), [lockfiles](locks/), [revisión del contrato](https://github.com/sdk-generator/stripe-sdk/blob/6872378a0b0e7db9619f5527300197cf7efccb48/contract/stripe-spec3.json).

El mismo transporte en memoria constató un GET a https://api.stripe.test/v1/customers/cus_1, sin cuerpo, con el mismo protocolo y mapa PSR-7 de cabeceras, incluidas Accept y Authorization. La respuesta fija se hidrató en la misma unión y DTO Customer con iguales valores de id, email, nombre, fecha y livemode. Se verificaron también la segunda y la última llamada del proceso. [Preflight y archivos incluidos](series-1/preflight.json).

## Tiempos en la imagen original

Medianas en ms. Cada celda de cambio muestra la razón de medianas de C frente a A y su intervalo bootstrap del 95 %. Los porcentajes de las fases son exploratorios. Los rangos no incluyen la incertidumbre por migrar a otra máquina, configuración o SAPI.

| Modo y serie | Fase | A | B | C | C vs A [IC 95 %] |
| --- | --- | ---: | ---: | ---: | --- |
| Sin OPcache · 1 | Primera llamada | 3,308 | 3,371 | 3,393 | +2,5 % [+0,8 %, +3,7 %] |
| Sin OPcache · 2 | Primera llamada | 3,285 | 3,357 | 3,359 | +2,3 % [+1,1 %, +2,9 %] |
| Sin OPcache · 1 | Cliente + primera | 3,946 | 4,006 | 4,016 | +1,8 % [+0,1 %, +3,0 %] |
| Sin OPcache · 2 | Cliente + primera | 3,922 | 3,972 | 3,983 | +1,6 % [+0,7 %, +2,6 %] |
| Caché de ficheros · 1 | Primera llamada | 1,208 | 1,219 | 1,245 | +3,1 % [+1,9 %, +4,5 %] |
| Caché de ficheros · 2 | Primera llamada | 1,207 | 1,210 | 1,211 | +0,3 % [−1,3 %, +1,8 %] |
| Caché de ficheros · 1 | Cliente + primera | 1,456 | 1,474 | 1,492 | +2,4 % [+1,4 %, +4,0 %] |
| Caché de ficheros · 2 | Cliente + primera | 1,459 | 1,453 | 1,460 | +0,0 % [−1,2 %, +1,5 %] |

- El lanzamiento del proceso hasta la primera instrucción del script ocupó unos 7,7–8,0 ms y Composer unos 0,44–0,45 ms sin OPcache o 0,17–0,18 ms con caché. Construir el cliente costó aproximadamente 0,62 ms sin OPcache y 0,24 ms con caché. Para A y C el tiempo mediano desde el lanzamiento hasta el primer resultado estuvo entre 13,65 y 13,90 ms sin OPcache y entre 9,67 y 9,87 ms con caché. Los cuatro intervalos de esa comparación admitieron cero.
- Sin OPcache, B fue un 1,9 % y un 2,2 % más lento que A en la primera llamada. El cambio adicional de B a C quedó entre −0,8 % y +1,7 % al considerar ambos intervalos. Con caché, los +2,2 % de C frente a B de la primera serie no se repitieron en la segunda (+0,0 %).
- En las siguientes 100 llamadas tras la segunda, B mejoró frente a A en los dos modos y las dos series (−1,3 a −2,6 %). Para C la mejora estuvo entre −0,8 y −2,3 % en las medianas. Dos de sus cuatro intervalos frente a A incluyen cero. Las latencias medianas en C fueron 42,4–42,5 µs sin OPcache y 39,0 µs con caché.
- Los archivos incluidos al acabar la primera llamada fueron 73/74/75 en A/B/C. Antes de ella fueron 32 en todos. El pico de memoria usada por PHP en C subió unos 42,5 KiB sin OPcache (+1,8 %) y 3,6 KiB con caché (+0,14 %). La reserva del asignador fue 4 MiB en todos los casos y el pico de RSS quedó cerca de 30,5–30,8 MiB en las tres variantes.
- Los 13.564 PHP generados sumaron 13.577.384 bytes en A/B y 13.807.454 bytes en C (+1,7 %). El tamaño generado y la memoria del proceso se midieron por separado.

[Serie 1 con medianas, IQR e intervalos](series-1/SUMMARY.md), [datos](series-1/raw.jsonl). [Serie 2 con medianas, IQR e intervalos](series-2/SUMMARY.md), [datos](series-2/raw.jsonl).

## Qué explica la diferencia

La totalidad del PHP generado de A y B y sus manifiestos originales son idénticos byte a byte. El cambio reproducible de primera llamada A → B sin OPcache, con dependencias comunes iguales, se atribuye al cambio de runtime. La disponibilidad de inputs separados queda aislada por B → C y el efecto adicional sin OPcache es incierto. En las tres variantes la primera llamada recorre la misma ruta y produce la misma respuesta hidratada.

El perfil se ejecutó después de los tiempos principales. El autoloader de Composer se instrumentó en procesos nuevos. Las fases se midieron con una copia de ApiClient en un directorio aparte. El perfil conserva 48 bloques completos (288 procesos) con ambos modos y se resume de forma descriptiva. Medianas en µs con OPcache desactivado.

| Fase perfilada | A | B | C |
| --- | ---: | ---: | ---: |
| Primera llamada instrumentada | 3.291,5 | 3.352,6 | 3.366,0 |
| Autoload total durante la primera llamada | 2.965,0 | 3.014,6 | 3.036,5 |
| Primera llamada excluido autoload | 332,3 | 344,1 | 331,7 |
| Construcción de metadatos excluido autoload | 9,3 | 9,3 | 6,8 |
| Preparación de la petición excluido autoload | 67,6 | 68,2 | 68,6 |
| Decodificación e hidratación excluido autoload | 43,4 | 46,7 | 44,0 |

La diferencia instrumentada de A a C fue de 74,5 µs en la llamada y de 71,5 µs dentro del autoload. Se calcularon medianas por fila, por lo que las fases no se suman directamente. A → B añade Model.php a los archivos ejecutados. C añade además Omitted.php. En este GET quedan sin cargar FormBody, QueryParams, Headers y CookieParams. El perfil acota el efecto a la carga de código y deja abierta la contribución exclusiva de cada archivo o cambio dentro del runtime, incluidos el coste de compilar cada clase y los efectos del sistema de archivos. Model forma parte de la arquitectura de validación que se conserva. [Perfil por fase y modo](profile/SUMMARY.md), [muestras del perfil](profile/raw.jsonl), [límites de validación](../../../../docs/INPUT_LIFECYCLE.md).

El +21,3 % histórico comparaba con generator 1.19/runtime 1.16 y el control posterior de 21 bloques mantenía un SDK legacy generado con el candidato. Los resultados de aquí cubren ambos lanzamientos completos y se interpretan con sus propios bloques y entorno. [Control histórico](../2026-12-08-stripe-startup/REPORT.md), [comparación de serialización](../2026-12-08-owned-serialization/REPORT.md).

## Cómo se midió

- Se ejecutaron 60 bloques por serie. Cada bloque lanzó un PHP nuevo por variante y modo, intercalando los tres SDK y el orden de los dos modos. Cada grupo de 12 bloques equilibró las seis permutaciones de A/B/C y ambos órdenes de modos. Las dos series usaron semillas distintas. Se conservaron los 720 procesos medidos y los preflight.
- Un proceso padre registró el reloj monotónico al lanzar PHP y cada hijo registró las fronteras de Composer, preparación del doble, construcción del cliente, primera llamada, segunda llamada y las 100 siguientes. La frontera del primer resultado se comparó con la del padre. El contenedor ya estaba iniciado, sin red, con el volumen de SDK de solo lectura y un CPU lógico asignado. El benchmark se ejecutó por sí solo, una vez terminadas la generación y las instalaciones. Las pruebas de equivalencia y el perfil fueron ejecuciones separadas.
- El modo cacheado usó opcache.enable_cli=1, opcache.file_cache_only=1, opcache.file_update_protection=0, JIT deshabilitado y cachés nuevas por variante y serie. Dos procesos con caché habilitada por variante precedieron a las muestras, el segundo para comprobar cobertura. El preflight verificó cobertura de los 73/74/75 archivos incluidos. Los SDK residían en el volumen Linux de Docker y la caché de ficheros estaba en el tmpfs de trabajo del contenedor. El modo sin OPcache usa los mismos ficheros con opcache.enable_cli=0. Ambos miden CLI nuevo en cada ejecución. Un worker PHP-FPM con OPcache en memoria compartida tiene otro ciclo de vida y queda fuera de este experimento.
- Los resúmenes presentan mediana y Q1–Q3 de cada celda. La incertidumbre del cambio relativo usa un bootstrap percentil con 20.000 réplicas de bloques completos, preservando el emparejamiento. Las comparaciones miden ruido de la ejecución local. La repetición de signo y magnitud en ambas series se usa para evaluar reproducibilidad. [Banderas y semillas de la serie 1](series-1/run.json), [serie 2](series-2/run.json).

## Repetición con una imagen reconstruida

La receta se ejecutó completa desde Git Bash de Windows. La imagen reconstruida conserva PHP 8.4.28 y Composer 2.11.2. Usa otro binario PHP y libc 2.41-12+deb13u5, frente a deb13u4 de la imagen original. Se conservaron por separado otras dos series de 60 bloques y un segundo perfil de 48 bloques, con los mismos commits, lockfiles, versiones de paquetes, hashes del PHP generado y del runtime, y resultados del preflight.

| Modo y serie | Fase | A (ms) | B (ms) | C (ms) | C vs A [IC 95 %] |
| --- | --- | ---: | ---: | ---: | ---: |
| Sin OPcache · 1 | Primera llamada | 3,263 | 3,313 | 3,331 | +2,1 % [+1,3 %, +3,1 %] |
| Sin OPcache · 2 | Primera llamada | 3,265 | 3,336 | 3,338 | +2,2 % [+1,4 %, +3,2 %] |
| Sin OPcache · 1 | Cliente + primera | 3,891 | 3,945 | 3,958 | +1,7 % [+0,8 %, +2,6 %] |
| Sin OPcache · 2 | Cliente + primera | 3,903 | 3,970 | 3,968 | +1,7 % [+0,9 %, +2,4 %] |
| Caché de ficheros · 1 | Primera llamada | 1,144 | 1,155 | 1,165 | +1,8 % [−1,1 %, +3,7 %] |
| Caché de ficheros · 2 | Primera llamada | 1,152 | 1,185 | 1,207 | +4,8 % [+3,7 %, +7,2 %] |
| Caché de ficheros · 1 | Cliente + primera | 1,385 | 1,387 | 1,401 | +1,1 % [−1,3 %, +3,0 %] |
| Caché de ficheros · 2 | Cliente + primera | 1,386 | 1,424 | 1,450 | +4,6 % [+2,7 %, +6,8 %] |

El coste de A a B sin OPcache volvió a distinguirse de cero. El cambio adicional de B a C quedó dentro de la incertidumbre en las dos series. Con caché, la segunda serie detectó un aumento pequeño y la primera admitió cero. En ambas, C mejoró entre un 0,7 % y un 1,3 % en las medianas de llamadas posteriores. La diferencia de A a C en el perfil sin OPcache volvió a concentrarse dentro del autoload (+35,6 µs de autoload en una diferencia instrumentada de +32,8 µs). Los intervalos de C frente a A desde lanzamiento hasta primer resultado admitieron cero en las cuatro series de ambas imágenes.

[Manifiesto de la imagen reconstruida](replay/environment.txt), [serie 1 y datos](replay/series-1/SUMMARY.md), [serie 2 y datos](replay/series-2/SUMMARY.md), [segundo perfil](replay/profile/SUMMARY.md).

## Cómo reproducir

Los scripts están en [benchmark/inputs/stripe-release](../../stripe-release/). Desde Bash, con los tres repositorios obtenidos, Docker y Python 3:

~~~bash
STRIPE_CPU=6 bash benchmark/inputs/stripe-release/reproduce.sh \
  /ruta/sdk-generator /ruta/sdk-runtime /ruta/stripe-sdk /tmp/stripe-release-replay
~~~

El script valida las dos etiquetas, exporta los commits fijados y usa los cinco lockfiles conservados con el informe. Construye una imagen con bases PHP y Composer por digest, prepara un volumen Linux dedicado y corre las dos series y el perfil. El límite de 1 GiB se aplica durante la generación e incluye el formateador. Los procesos medidos usan el límite de 128 MiB. En Git Bash de Windows, usar STRIPE_PYTHON=python si el ejecutable disponible tiene ese nombre. STRIPE_CPU es opcional, con 6 como CPU lógico de la medición original. Si está disponible la imagen original sdkgen-php identificada por ID en el manifiesto, STRIPE_IMAGE=sdkgen-php permite reutilizarla sin reconstruirla.

Se verificaron los dos workflows de paquete en los commits exactos de los PR. Los cambios de esta entrega son los instrumentos y sus resultados. [CI del generador](https://github.com/sdk-generator/sdk-generator/actions/runs/48090656511), [CI del runtime](https://github.com/sdk-generator/sdk-runtime/actions/runs/48074492562).

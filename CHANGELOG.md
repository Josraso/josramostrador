# Changelog

## 1.3.4 - 2026-11-30

- Cortes: nuevo campo "Para cuántas personas da cada tamaño", en el orden de los tamaños (ej. 1, 2, 3). Lo que ponga el carnicero manda en la ficha y el mostrador; los gramos por adulto quedan solo para los tamaños sin número, y la calculadora usa lo que sale de esos números.
- Cuestionario: en vez de los gramos por persona, pregunta tamaño a tamaño para cuántas personas da (con medias). Sale en el resumen y en el Excel.
- Excel: columna nueva al final de la hoja Cortes, "Para cuántas personas da cada tamaño". Los Excel de antes se siguen pudiendo subir.

## 1.3.3 - 2026-11-30

- Ficha y mostrador avisan de que el transporte va aparte: "Más el transporte, gratis desde X €", con el aviso de portes debajo (por ejemplo, Baleares y sábados).
- Ajustes > Portes: importe de portes gratis propio (vacío = el de la tienda; 0 = no decir nada de portes gratis) y la barra de "te faltan X € para los portes gratis" del mostrador se puede quitar.

## 1.3.2 - 2026-11-29

- Cuestionario, tamaños: ya no decimos nosotros cuántas piezas salen. El carnicero toca un peso que conoce y debajo pone cuántas piezas saca de él, con + y − o escribiéndolo (de 1 kg saco 3 → cada pieza ~335 g). Si sale una sola, deja el 1. Puede tocar varios pesos si corta de varios tamaños.
- Al tocar una carne ya hecha pregunta "¿Quieres modificar algo?". Si dice que sí, vuelve a hacerle las preguntas desde el principio con lo que ya puso; si dice que no, vuelve a la lista.

## 1.3.1 - 2026-11-29

- Cuestionario: los tamaños se eligen tocando los pesos que corta (100 g, 250 g, 1 kg...), con cuántos salen de un kilo debajo y el visto en los marcados. Se puede escribir otro peso. Ya no hay que elegir entre "de un kilo saco" y "cada pieza pesa".
- No deja seguir sin marcar al menos un peso.
- Al acabar cada carne sale cómo lo verá el cliente, como en la ficha (peso, para cuántos, precio por pieza y un ejemplo con el total), y debajo todo lo contado con un botón "Cambiar" en cada cosa que lleva directo a esa pregunta y vuelve al resumen.
- Una carne ya hecha se abre en su resumen para cambiar lo que sea, sin ir atrás pregunta a pregunta.
- Consejos: puede añadir otras formas de hacerlo (guisado, rebozado...). En el Excel van con lo que debe saber el cliente.
- Fuera la pregunta de los packs.

## 1.3.0 - 2026-11-29

- Cuestionario web para el carnicero, en lugar de rellenar el Excel: pregunta paso a paso, con botones grandes, y enseña cómo lo verá el cliente.
- Empieza por la carne y lo que sabe de memoria: "de 1 kg saco 4" o "cada pieza pesa 300 g". De ahí salen los tamaños, el precio de cada pieza y para cuántas personas da.
- Se guarda solo en la tienda mientras escribe: puede seguir otro día o desde otro aparato con el mismo enlace, y volver atrás cuando quiera.
- Nueva pestaña Cuestionario: creas el enlace con las carnes ya puestas (sale la lista de productos del módulo) y las preguntas de clientes, ves cómo va cada uno, lo descargas en el Excel de siempre o lo importas con la vista previa.

## 1.2.3 - 2026-11-29

- Mostrador en PC: la ventana de cada pieza es ancha y centrada, con las opciones a la izquierda y el resumen con el botón a la derecha. Cabe sin hacer scroll.
- En el móvil, el botón "Pónmelo en la báscula" con el total se queda fijo abajo mientras eliges.

## 1.2.2 - 2026-11-29

- Mostrador: la ventana de cada pieza va por pasos (tamaño, cuántas, cómo se envasa), cada tamaño dice para cuántas personas da y abajo hay un resumen como el de la ficha: qué te llevas, kilos en total, para cuántos da, el desglose, el total y entre qué pesos va cada pieza.
- Envasado como dos opciones claras (todo junto o al vacío una a una) en vez de una casilla.
- Packs con el mismo resumen y lo que te ahorras frente a comprar las piezas sueltas.
- Al cambiar una opción, la ventana ya no vuelve arriba.

## 1.2.1 - 2026-11-29

- Mostrador sin migas de pan y pegado al menú.
- Se ocultan en esa página los botones flotantes de otros módulos (WhatsApp, chats, volver arriba...). La cabecera fija y el botón de las cookies se quedan. Se puede desactivar.
- Ya no salta la ventana de "producto añadido" de la plantilla: el carrito de la cabecera se actualiza sin ella.
- Vitrina alineada: fotos recortadas al mismo tamaño y pizarras iguales aunque el nombre sea largo.
- Segundos de la báscula y de la etiqueta configurables (por defecto 1,5 y 2,5).

## 1.2.0 - 2026-11-29

- Página del mostrador (/mostrador): el carnicero saluda y atiende, la vitrina enseña las piezas, la báscula las pesa con su etiqueta y caen en la bolsa, que es el carrito de la tienda.
- Va dentro de la plantilla de la tienda, a todo lo ancho, con "Volver a la tienda" arriba y en la barra de la báscula, que se queda a la vista.
- Nueva pestaña Mostrador: cerrado, solo vista previa con enlace secreto o abierto a todos; dirección, título y texto para Google; nombre, saludo e imagen del carnicero (vale GIF o WebP animado); qué productos salen, en qué orden y con qué foto.
- El carnicero usa lo que ya hay en el módulo: ocasiones, comensales, lo que hay que saber de cada producto y preguntas frecuentes. Mismo cálculo que la calculadora de la ficha.
- Móvil: piezas de tres en tres, sin desplazar de lado.
- Estadísticas: visitas al mostrador, consejos pedidos y lo que se añade desde ahí.

## 1.1.0 - 2026-11-29

- Precio exacto por kilo: cada pieza vale €/kg × peso anunciado (1 kg a 10 € = 10 €, 2 kg = 20 €). El margen de gramos del corte solo cuenta para el peso de envío.
- El precio por unidad nativo de PrestaShop queda igual al €/kg del módulo, el mismo en todos los tamaños.
- Al actualizar se recalculan las combinaciones de todos los productos con el precio nuevo.
- Ficha: "~" con la explicación de peso aproximado debajo de los tamaños.
- Calculadora: dice cuánta carne hace falta, enseña las 3 opciones que más se ajustan con los kilos totales y el precio, nunca se queda corta y lleva botón para añadir una más "para repetir".
- Asistente y calculadora arriba del selector; el chat se abre dentro de la ficha, sin cruzarse con WhatsApp u otros botones flotantes. El botón flotante es opcional (Ajustes).
- Excel: vista previa antes de importar (qué es nuevo, qué cambia con el valor antes y después, y qué se salta y por qué). El importador ya no crea productos: de la hoja Productos solo actualiza los que ya están elegidos en el módulo.

## 1.0.2 - 2026-11-29

- Ficha: el selector por piezas se coloca debajo del precio, en el sitio de las variantes (revisado con la plantilla de warehousechild y las tarjetas de josrafichaproducto).
- Si el bloque de variantes solo tenía el tamaño de pieza, se oculta entero para que no quede un hueco.

## 1.0.1 - 2026-11-28

- Portes en la ficha: el cálculo ya no crea una dirección temporal, que fallaba en países que piden DNI ("La propiedad Address->dni está vacía"). Usa directamente la zona de la provincia elegida con los productos de la ficha y del carrito.

## 1.0.0 - 2026-11-28

Primera versión.

- Venta por piezas: una combinación por tamaño de pieza y la cantidad del carrito son las piezas.
- Precio cerrado por pieza: €/kg × (gramos + margen del corte). Peso de envío con el mismo margen.
- Combinaciones creadas y recalculadas por el módulo. No toca productos con combinaciones de otros atributos.
- Envasado al vacío individual como línea aparte del pedido, ligada a las piezas.
- Packs comerciales como packs nativos de PrestaShop (el stock sale de las piezas).
- Portes en la ficha con el cálculo de la tienda (transportistas, zonas, módulos de cajas y portes gratis).
- Calculadora por comensales y ocasión, y asistente guiado con los consejos del comercio y sus preguntas frecuentes.
- Enlace desde la ficha por kilos a la ficha por piezas.
- Configuración por pestañas, cuestionario en Excel para exportar e importar, y estadísticas de uso.
- Hook propio displayJosraMostrador para colocar el selector donde se quiera.
- Actualizaciones desde el servidor de josra y licencia por dominio.

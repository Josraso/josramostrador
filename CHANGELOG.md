# Changelog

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

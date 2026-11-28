{**
 * josramostrador - resumen en la ficha del producto (back-office)
 * @author josra
 *}
<div class="panel" id="josramostrador-tab">
  <h3><i class="icon-cut"></i> Venta por piezas</h3>
  {if $jrm_cfg}
    <p>
      Este producto se vende por piezas con el corte <strong>{$jrm_profile.name|escape:'html':'UTF-8'}</strong>,
      tamaños <strong>{$jrm_cfg.sizes|escape:'html':'UTF-8'} g</strong> y
      <strong>{$jrm_price_kg|escape:'html':'UTF-8'} €/kg</strong>.
      {if $jrm_cfg.active}Se muestra en la ficha.{else}Ahora está <strong>desactivado</strong> en la ficha.{/if}
    </p>
    {if !$jrm_sizes}
      <p class="alert alert-warning">Todavía no tiene las combinaciones de tamaño. Ábrelo en el módulo y guárdalo para crearlas.</p>
    {else}
      <p class="help-block">Las combinaciones de tamaño las crea el módulo con el precio cerrado y el peso de envío. Si cambias el precio por kilo o los tamaños, hazlo en el módulo para que se recalculen.</p>
    {/if}
    <a class="btn btn-default" href="{$jrm_url_edit|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-pencil"></i> Editar en Mostrador por piezas</a>
  {elseif $jrm_is_kilo}
    <p>Este producto se vende por kilos y su ficha enlaza al producto por piezas con ID {$jrm_is_kilo|intval}.</p>
    <a class="btn btn-default" href="{$jrm_url_list|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-list"></i> Ver los productos por piezas</a>
  {else}
    <p>Este producto se vende como siempre. Para venderlo por piezas, mejor usa una copia o un producto nuevo y configúralo en el módulo con el ID {$jrm_id_product|intval}.</p>
    <a class="btn btn-default" href="{$jrm_url_new|escape:'html':'UTF-8'}" target="_blank" rel="noopener"><i class="icon-plus"></i> Configurar un producto por piezas</a>
  {/if}
</div>

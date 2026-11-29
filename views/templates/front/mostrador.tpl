{**
 * josramostrador - página del mostrador
 * @author josra
 *}
{extends file='page.tpl'}

{block name='page_header_container'}{/block}

{block name='page_content_container'}
<section id="jrm-counter" class="jrmc">
  <div class="jrmc-top">
    <a class="jrmc-home" href="{$jrm_home|escape:'html':'UTF-8'}">&larr; Volver a la tienda</a>
    <h1 class="jrmc-title">{$jrm_title|escape:'html':'UTF-8'}</h1>
    {if $jrm_preview}<span class="jrmc-preview">Vista previa: los clientes todavía no la ven</span>{/if}
  </div>

  {if !$jrm_has_items}
    <p class="jrmc-empty">Ahora mismo no hay nada en el mostrador. <a href="{$jrm_home|escape:'html':'UTF-8'}">Ver la tienda</a></p>
  {else}
  <div class="jrmc-shop">
    <div class="jrmc-scene">
      <div class="jrmc-back" aria-live="polite">
        <div class="jrmc-butcher" data-jrmc="butcher" aria-hidden="true">
          {if $jrm_butcher_img}
            <img src="{$jrm_butcher_img|escape:'html':'UTF-8'}" alt="">
          {else}
          <svg viewBox="0 0 120 150">
            <rect x="18" y="98" width="84" height="52" rx="18" fill="#fbfbfb"/>
            <rect x="30" y="100" width="60" height="50" rx="6" fill="#fff" stroke="#e3e3e3"/>
            <path d="M30 112h60M30 124h60M30 136h60" stroke="#c9373b" stroke-width="2.4" opacity=".75"/>
            <path d="M44 100l-6-10h44l-6 10" fill="#fff"/>
            <g class="jrmc-arm"><path d="M92 104c10-8 16-24 14-36" stroke="#fbfbfb" stroke-width="13" stroke-linecap="round" fill="none"/><circle cx="106" cy="64" r="8" fill="#efc19b"/></g>
            <rect x="52" y="82" width="16" height="14" rx="4" fill="#e7b38e"/>
            <ellipse cx="60" cy="58" rx="27" ry="30" fill="#f1c7a1"/>
            <ellipse cx="33" cy="60" rx="5" ry="7" fill="#e7b38e"/><ellipse cx="87" cy="60" rx="5" ry="7" fill="#e7b38e"/>
            <path d="M31 40c0-16 13-24 29-24s29 8 29 24c-8-4-18-6-29-6s-21 2-29 6z" fill="#fff" stroke="#e3e3e3"/>
            <rect x="31" y="36" width="58" height="8" rx="3" fill="#8e1b22"/>
            <circle cx="49" cy="56" r="3.3" fill="#2a1d18"/><circle cx="71" cy="56" r="3.3" fill="#2a1d18"/>
            <rect class="jrmc-lid" x="44" y="51" width="32" height="9" fill="#f1c7a1"/>
            <path d="M44 49q5-3 10 0M66 49q5-3 10 0" stroke="#5a3a26" stroke-width="2.2" fill="none" stroke-linecap="round"/>
            <ellipse cx="60" cy="66" rx="4" ry="3" fill="#e3a982"/>
            <path d="M46 72c4-4 9-4 14-1 5-3 10-3 14 1-4 2-9 3-14 1-5 2-10 1-14-1z" fill="#5a3a26"/>
            <path class="jrmc-mouth" d="M53 77q7 6 14 0z" fill="#8a3b32"/>
            <circle cx="42" cy="68" r="4" fill="#f0a99a" opacity=".55"/><circle cx="78" cy="68" r="4" fill="#f0a99a" opacity=".55"/>
          </svg>
          {/if}
        </div>
        <div class="jrmc-bubble">
          <div class="jrmc-who">{$jrm_butcher_label|escape:'html':'UTF-8'}</div>
          <p data-jrmc="say"></p>
          <div class="jrmc-choices" data-jrmc="choices"></div>
        </div>
      </div>
      <div class="jrmc-counter">
        <div class="jrmc-glass">
          <div class="jrmc-glass__title">Hoy en el mostrador</div>
          <div class="jrmc-trays" data-jrmc="trays"></div>
        </div>
        <div class="jrmc-front" aria-hidden="true"></div>
        <p class="jrmc-hint">Toca una pieza y te la pongo en la báscula. Precio exacto por kilo; el peso es aproximado porque se corta a mano, pero pagas lo que ves, ni más ni menos.</p>
      </div>
    </div>

    <aside class="jrmc-station">
      <div class="jrmc-scale">
        <div class="jrmc-ticket" data-jrmc="ticket"></div>
        <div class="jrmc-pan" data-jrmc="pan"></div>
        <div class="jrmc-screen">
          <div class="jrmc-l">Peso</div><div class="jrmc-l jrmc-r">Importe</div>
          <div class="jrmc-v" data-jrmc="wv">0,000</div><div class="jrmc-v jrmc-r" data-jrmc="pv">0,00</div>
          <div class="jrmc-k" data-jrmc="kv">€/kg —</div>
        </div>
      </div>
      <div class="jrmc-bagbox">
        <button type="button" class="jrmc-bagbtn" data-jrmc="bagbtn" aria-label="Ver la bolsa">
          <svg viewBox="0 0 80 90" aria-hidden="true"><path d="M26 26c0-10 6-17 14-17s14 7 14 17" stroke="#8a6a4a" stroke-width="4" fill="none"/><path d="M10 26h60l-5 60H15z" fill="#d7b48a"/><path d="M10 26h60l-2 10H12z" fill="#c49e72"/></svg>
          <span class="jrmc-badge" data-jrmc="badge">0</span>
        </button>
        <div class="jrmc-total"><div class="jrmc-total__l">En la bolsa</div><div class="jrmc-total__v" data-jrmc="tot">0,00 €</div><div class="jrmc-total__f" data-jrmc="free"></div></div>
        <button type="button" class="jrmc-btn" data-jrmc="checkout">Ver la bolsa y pagar</button>
        <a class="jrmc-home2" href="{$jrm_home|escape:'html':'UTF-8'}" aria-label="Volver a la tienda"><span aria-hidden="true">&larr;</span> <span class="jrmc-home2__t">Volver a la tienda</span></a>
      </div>
    </aside>
  </div>
  {/if}

  <div class="jrmc-veil" data-jrmc="veil"></div>
  <div class="jrmc-sheet" data-jrmc="sheet" role="dialog" aria-modal="true" aria-label="Detalle"></div>
</section>
{/block}

{if $items}
<div class="pagination">
    {foreach $items as $item}
        {if $item.ellipsis}
            <span>{$item.label|escape:'html'}</span>&nbsp;
        {elseif $item.current}
            <span class="current">{$item.label|escape:'html'}</span>&nbsp;
        {elseif $item.url neq ''}
            <a href="{$item.url|escape:'html'}">{$item.label|escape:'html'}</a>&nbsp;
        {else}
            <span>{$item.label|escape:'html'}</span>&nbsp;
        {/if}
    {/foreach}
</div>
{/if}

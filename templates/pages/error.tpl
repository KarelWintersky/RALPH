{extends file="layout.tpl"}

{block name="content"}
<div class="container">
    <h1>{$status} — {$title|escape:'html'}</h1>
    <p>{$message|escape:'html'}</p>
    {if $details neq ''}
        <pre>{$details|escape:'html'}</pre>
    {/if}
</div>
{/block}

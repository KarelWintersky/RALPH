{extends file="layout.tpl"}

{block name="content"}
<div class="container">
    <h1>{$title|default:'RALPH'|escape:'html'}</h1>
    <p>Redis administration, rebuilt on Arris.</p>
</div>
{/block}

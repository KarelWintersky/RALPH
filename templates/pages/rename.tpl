{extends file="layout.tpl"}

{block name="content"}
<h2>Edit Name of {$key_html}</h2>

{if $error neq ''}
<div class="exception"><h3>{$error|escape:'html'}</h3></div>
{/if}

<form action="{$action_url|escape:'html'}" method="post">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />
    <input type="hidden" name="old" value="{$old_html}" />

    <p>
        <label for="key">Key:</label>
        <input type="text" name="key" id="key" size="30" value="{$key_html}">
    </p>

    <input type="submit" class="button" value="Rename">
</form>
{/block}

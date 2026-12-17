{extends file="layout.tpl"}

{block name="content"}
<h2>Edit TTL</h2>

{if $error neq ''}
<div class="exception"><h3>{$error|escape:'html'}</h3></div>
{/if}

<form action="{$action_url|escape:'html'}" method="post">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />

    <p>
        <label for="key">Key:</label>
        <input type="text" name="key" id="key" size="30" value="{$key_html}">
    </p>

    <p>
        <label for="ttl"><abbr title="Time To Live">TTL</abbr>:</label>
        <input type="number" min="-1" name="ttl" id="ttl" size="30" value="{$ttl_value|escape:'html'}">
        <span class="info">(-1 to remove the TTL)</span>
    </p>

    <input type="submit" class="button" value="Edit TTL">
</form>
{/block}

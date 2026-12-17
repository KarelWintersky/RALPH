{extends file="layout.tpl"}

{block name="content"}
<h2>Export {$key_html}</h2>

<form action="{$action_url|escape:'html'}" method="post">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />

    <p>
        <label for="type">Type:</label>
        <select name="type" id="type">
            <option value="redis" {if $type eq 'redis'}selected="selected"{/if}>Redis</option>
            <option value="json" {if $type eq 'json'}selected="selected"{/if}>JSON</option>
        </select>
    </p>

    {if !$has_key}
    <p>
        <label for="filter">Filter:</label>
        <input type="text" name="filter" />
    </p>

    <p>
        <label for="transform">Tranform:</label>
        <input type="text" name="transform" />
    </p>
    {/if}

    <input type="submit" class="button" value="Export">
</form>
{/block}

{extends file="layout.tpl"}

{block name="content"}
<h2>{if $edit}Edit{else}Add{/if}</h2>

{if $error neq ''}
<div class="exception"><h3>{$error|escape:'html'}</h3></div>
{/if}

<form action="{$action_url|escape:'html'}" method="post">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />

    <p>
        <label for="type">Type:</label>
        <select name="type" id="type">
            <option value="string" {if $type eq 'string'}selected="selected"{/if}>String</option>
            <option value="hash" {if $type eq 'hash'}selected="selected"{/if}>Hash</option>
            <option value="list" {if $type eq 'list'}selected="selected"{/if}>List</option>
            <option value="set" {if $type eq 'set'}selected="selected"{/if}>Set</option>
            <option value="zset" {if $type eq 'zset'}selected="selected"{/if}>ZSet</option>
        </select>
    </p>

    <p>
        <label for="key">Key:</label>
        <input type="text" name="key" id="key" size="30" value="{$key_html}">
    </p>

    <p id="hkeyp">
        <label for="hkey">Hash key:</label>
        <input type="text" name="hkey" id="hkey" size="30" value="{$hkey_html}">
    </p>

    <p id="indexp">
        <label for="index">Index:</label>
        <input type="text" name="index" id="index" size="30" value="{$index_value|escape:'html'}">
        <span class="info">empty to append, -1 to prepend</span>
    </p>

    <p id="scorep">
        <label for="score">Score:</label>
        <input type="text" name="score" id="score" size="30" value="{$score_value|escape:'html'}">
    </p>

    <p>
        <label for="value">Value:</label>
        <textarea name="value" id="value" cols="80" rows="20">{$value_html}</textarea>
    </p>

    <input type="hidden" name="oldvalue" value="{$oldvalue_html}" />

    <input type="submit" class="button" value="{if $edit}Edit{else}Add{/if}">
</form>
{/block}

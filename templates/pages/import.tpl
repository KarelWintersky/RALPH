{extends file="layout.tpl"}

{block name="content"}
<h2>Import</h2>

{if $error neq ''}
<div class="exception"><h3>{$error|escape:'html'}</h3></div>
{/if}

<form action="{$action_url|escape:'html'}" method="post">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />

    <p>
        <label for="commands">Commands:<br>
            <br>
            <span class="info">
Valid are:<br>
SET<br>
HSET<br>
LPUSH<br>
RPUSH<br>
LSET<br>
SADD<br>
ZADD
            </span>
        </label>
        <textarea name="commands" id="commands" cols="80" rows="20">{$commands_html}</textarea>
    </p>

    <input type="submit" class="button" value="Import">
</form>
{/block}

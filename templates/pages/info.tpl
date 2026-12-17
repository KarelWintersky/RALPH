{extends file="layout.tpl"}

{block name="content"}
<h2>Info</h2>

<form action="{$reset_url|escape:'html'}" method="post" class="inline-action">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}">
    <button type="submit" class="link-button reset">Reset usage statistics</button>
</form>

<table>
    <tr><th><div>Key</div></th><th><div>Value</div></th></tr>
    {foreach $rows as $row}
    <tr{if $row.alt} class="alt"{/if}>
        <td><div>{$row.key_html}</div></td>
        <td><pre>{$row.value_html}</pre></td>
    </tr>
    {/foreach}
</table>
{/block}

<table>
    <tr><th><div>Key</div></th><th><div>Value</div></th><th><div>&nbsp;</div></th><th><div>&nbsp;</div></th></tr>
    {foreach $rows as $row}
    <tr{if $row.alt} class="alt"{/if}>
        <td><div>{$row.hkey_html}</div></td>
        <td><div class="data">{$row.value_html}</div></td>
        <td><div><a href="{$row.edit_url|escape:'html'}"><img src="/assets/images/edit.png" width="16" height="16" title="Edit" alt="[E]"></a></div></td>
        <td><div><a href="{$row.delete_url|escape:'html'}" class="delval"><img src="/assets/images/delete.png" width="16" height="16" title="Delete" alt="[X]"></a></div></td>
    </tr>
    {/foreach}
</table>

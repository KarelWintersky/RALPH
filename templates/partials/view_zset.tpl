<table>
    <tr><th><div>Score</div></th><th><div>Value</div></th><th><div>&nbsp;</div></th><th><div>&nbsp;</div></th></tr>
    {foreach $rows as $row}
    <tr{if $row.alt} class="alt"{/if}>
        <td><div>{$row.score}</div></td>
        <td><div class="data">{if $row.link_url neq ''}<a href="{$row.link_url|escape:'html'}">{$row.value_html}</a>{else}{$row.value_html}{/if}</div></td>
        <td><div><a href="{$row.edit_url|escape:'html'}"><img src="/assets/images/edit.png" width="16" height="16" title="Edit" alt="[E]"></a></div></td>
        <td><div><a href="{$row.delete_url|escape:'html'}" class="delval"><img src="/assets/images/delete.png" width="16" height="16" title="Delete" alt="[X]"></a></div></td>
    </tr>
    {/foreach}
</table>

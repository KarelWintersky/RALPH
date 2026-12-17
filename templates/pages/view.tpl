{extends file="layout.tpl"}

{block name="content"}
{if $invalid_key}
    Invalid key
{else}
    <h2>{$key_html}
        {if $exists}
        <a href="{$rename_url|escape:'html'}"><img src="/assets/images/edit.png" width="16" height="16" title="Rename" alt="[R]"></a>
        <a href="{$delete_key_url|escape:'html'}" class="delkey"><img src="/assets/images/delete.png" width="16" height="16" title="Delete" alt="[X]"></a>
        <a href="{$export_url|escape:'html'}"><img src="/assets/images/export.png" width="16" height="16" title="Export" alt="[E]"></a>
        {/if}
    </h2>

    {if $exception_html neq ''}
    <div class="exception">
        <h3>{$exception_html}</h3>
    </div>
    {/if}

    {if $not_found}
        This key does not exist.
    {else}
        <table>
            <tr><td><div>Type:</div></td><td><div>{$type|escape:'html'}</div></td></tr>
            <tr><td><div><abbr title="Time To Live">TTL</abbr>:</div></td><td><div>{$ttl_text|escape:'html'} <a href="{$ttl_url|escape:'html'}"><img src="/assets/images/edit.png" width="16" height="16" title="Edit TTL" alt="[E]" class="imgbut"></a></div></td></tr>
            {if $encoding_html !== null}
            <tr><td><div>Encoding:</div></td><td><div>{$encoding_html}</div></td></tr>
            {/if}
            <tr><td><div>Size:</div></td><td><div>{$size}{$size_suffix|escape:'html'}</div></td></tr>
        </table>

        {if $pagination_top}
            {include file="partials/pagination.tpl" items=$pagination_top}
        {/if}

        {if $partial neq ''}
            {include file=$partial}
        {/if}

        {if $add_value_url neq ''}
        <p>
            <a href="{$add_value_url|escape:'html'}" class="add">Add another value</a>
        </p>
        {/if}

        {if $pagination_bottom}
            {include file="partials/pagination.tpl" items=$pagination_bottom}
        {/if}
    {/if}
{/if}
{/block}

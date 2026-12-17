{extends file="layout.tpl"}
{include file="partials/tree.tpl"}

{block name="content"}
<div id="sidebar">
<div id="header">
    <h1 class="logo"><a href="{$overview_url|escape:'html'}">{$app_name|escape:'html'}</a></h1>

    <p>
        <select id="server">
            {foreach $server_options as $option}
            <option value="{$option.value}"{if $option.selected} selected="selected"{/if}>{$option.label_html}</option>
            {/foreach}
        </select>

        {if $databases > 1}
        <select id="database">
            {foreach $db_options as $option}
            <option value="{$option.value}"{if $option.selected} selected="selected"{/if}>{$option.label_html}</option>
            {/foreach}
        </select>
        {/if}
    </p>

    <p>
        {if $is_logged_in}
        <form action="{$logout_url|escape:'html'}" method="post" class="inline-action">
            <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}">
            <button type="submit" class="image-button"><img src="/assets/images/logout.png" width="16" height="16" title="Logout" alt="[L]"></button>
        </form>
        {/if}
        <a href="{$info_url|escape:'html'}"><img src="/assets/images/info.png" width="16" height="16" title="Info" alt="[I]"></a>
        <a href="{$export_url|escape:'html'}"><img src="/assets/images/export.png" width="16" height="16" title="Export" alt="[E]"></a>
        <a href="{$import_url|escape:'html'}"><img src="/assets/images/import.png" width="16" height="16" title="Import" alt="[I]"></a>
        {if $can_flush}
        <a href="{$flush_url|escape:'html'}" id="flush"><img src="/assets/images/flush.png" width="16" height="16" title="Flush" alt="[F]"></a>
        {/if}
    </p>

    <p>
        <a href="{$add_url|escape:'html'}" class="add">Add another key</a>
    </p>

    <p>
        <input type="text" id="server_filter" size="14" value="{$server_filter_html}" placeholder="type here to server filter" class="info">
        <button id="btn_server_filter">Filter!</button>
    </p>

    <p>
        <input type="text" id="filter" size="24" value="type here to filter" placeholder="type here to filter" class="info">
    </p>
    <button id="selected_all_keys">Select all</button>
    <button id="operations">
        <a href="{$batch_delete_url|escape:'html'}" class="batch_del">Delete selected<img src="/assets/images/delete.png" style="width: 1em;height: 1em;vertical-align: middle;" title="Delete selected" alt="[X]"></a>
    </button>
</div>
<div id="keys">
    <div class="info">
        scanned {$keys_count} keys{if $scan_reached}, reached scanmax{/if}
    </div>
    <ul>
        {if $tree_items}
        <li class="folder">
            <div class="icon">Keys&nbsp;<span class="info">({$tree_items|count})</span></div>
            <ul>
                {call name=render_tree nodes=$tree_items}
            </ul>
        </li>
        {/if}
    </ul>
</div><!-- #keys -->
</div><!-- #sidebar -->

<div id="resize"></div>
<div id="resize-layover"></div>

<div id="frame">
    <iframe src="{$iframe_url|escape:'html'}" id="iframe" frameborder="0" scrolling="0"></iframe>
</div><!-- #frame -->
{/block}

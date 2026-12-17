{function name=render_tree nodes=[]}
    {foreach $nodes as $node}
        {if $node.type eq 'key'}
            <li{if $node.classes neq ''} class="{$node.classes}"{/if}>
                <input type="checkbox" name="checked_keys" value="{$node.fullkey_html}" />
                <a href="{$node.view_url|escape:'html'}" title="{$node.title_html}">{$node.name_html}{if $node.has_len}<span class="info">({$node.len})</span>{/if}</a>
            </li>
        {elseif $node.type eq 'folder'}
            <li class="folder{if $node.collapsed} collapsed{/if}{if $node.is_last} last{/if}">
                <div class="icon">{$node.name_html}&nbsp;<span class="info">({$node.count})</span>
                    {if $node.delete_url neq ''}<a href="{$node.delete_url|escape:'html'}" class="deltree"><img src="/assets/images/delete.png" width="10" height="10" title="Delete tree" alt="[X]"></a>{/if}
                </div>
                <ul>
                    {call name=render_tree nodes=$node.children}
                </ul>
            </li>
        {/if}
    {/foreach}
{/function}

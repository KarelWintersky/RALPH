{extends file="layout.tpl"}

{block name="content"}
{foreach $servers as $server}
<div class="server">
    <h2>{$server.name_html}</h2>

    {if $server.down}
    <div style="text-align:center;color:red">Server Down</div>
    {else}
    <table>
        <tr><td><div>Redis version:</div></td><td><div>{$server.redis_version_html}</div></td></tr>
        <tr><td><div>Keys:</div></td><td><div>{$server.keys}</div></td></tr>
        <tr><td><div>Memory used:</div></td><td><div>{$server.memory|escape:'html'}</div></td></tr>
        <tr><td><div>Uptime:</div></td><td><div>{$server.uptime|escape:'html'}</div></td></tr>
        <tr><td><div>Last save:</div></td><td><div>{$server.last_save_html|escape:'html'}
            <form action="{$server.save_url|escape:'html'}" method="post" class="inline-action">
                <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}">
                <button type="submit" class="image-button"><img src="/assets/images/save.png" width="16" height="16" title="Save Now" alt="[S]" class="imgbut"></button>
            </form>
        </div></td></tr>
    </table>
    {/if}
</div>
{/foreach}

<p class="clear">
    <a href="https://github.com/ErikDubbelboer/phpRedisAdmin" target="_blank">phpRedisAdmin on GitHub</a>
</p>
<p>
    <a href="https://redis.io/documentation" target="_blank">Redis Documentation</a>
</p>
{/block}

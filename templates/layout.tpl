<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="format-detection" content="telephone=no">
    <title>{if isset($page_title) && $page_title neq ''}{$page_title|escape:'html'}{else}{$app_name|default:'RALPH'|escape:'html'}{/if}</title>
    {if isset($css)}{foreach $css as $cssFile}
    <link rel="stylesheet" href="/assets/css/{$cssFile|escape:'url'}.css?v=1" media="all">
    {/foreach}{/if}
    <link rel="shortcut icon" href="/assets/images/favicon.png">
    {if isset($js)}{foreach $js as $jsFile}
    <script src="/assets/js/{$jsFile|escape:'url'}.js?v=1"></script>
    {/foreach}{/if}
    <script nonce="{$csp_nonce|default:''|escape:'html'}">
        var phpRedisAdmin_csrfToken = '{$csrf_token|default:''|escape:'javascript'}';
    </script>
</head>
<body>
{block name="content"}{/block}
</body>
</html>

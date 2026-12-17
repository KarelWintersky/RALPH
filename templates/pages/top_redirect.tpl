{extends file="layout.tpl"}

{block name="content"}
<script nonce="{$csp_nonce|escape:'html'}">
    top.location.href = '{$target_url|escape:'javascript'}';
</script>
{/block}

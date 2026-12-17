{extends file="layout.tpl"}

{block name="content"}
<h1 class="logo">{$app_name|escape:'html'}</h1>

<form class="form-signin" method="post" action="/login{if $return neq '/'}?return={$return|escape:'url'}{/if}">
    <input type="hidden" name="csrf" value="{$csrf_token|escape:'html'}" />
    <input type="hidden" name="return" value="{$return|escape:'html'}" />
    <h2 class="form-signin-heading">Please log in</h2>

    {if $error neq ''}
    <div class="invalid-credentials">
        <h3>{$error|escape:'html'}</h3>
        <p>Please try again.</p>
    </div>
    {/if}

    <label for="inputUser" class="sr-only">Email</label>
    <input type="email" name="email" id="inputUser" class="form-control"
           placeholder="Email" value="{$email|escape:'html'}" required autofocus>

    <label for="inputPassword" class="sr-only">Password</label>
    <input type="password" name="password" id="inputPassword" class="form-control"
           placeholder="Password" required>

    <div class="login-remember">
        <label><input type="checkbox" name="remember" value="1" {if $remember}checked="checked"{/if}> Remember me</label>
    </div>

    <button class="btn btn-lg btn-primary btn-block" type="submit">Log in</button>
</form>
{/block}

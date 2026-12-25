<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">{$dns_t.nav_service|escape}</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.nav_domains|escape}</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">{$dns_t.nav_import|escape}</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.back_to|replace:':name':$zone.name|escape}</a></p>
    <h2>{$dns_t.redirects_title|replace:':name':$zone.name|escape}</h2>
    <p>{$dns_t.redirects_intro|escape}</p>
    {if !$zone_live}<div class="alert alert-warning">{$dns_t.zone_not_live|escape}</div>{/if}

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.try_again|escape}</a>
        </div>
    {elseif $redirects|@count == 0}
        <p>{$dns_t.redirects_empty|escape}</p>
    {else}
        <table class="table" role="table" aria-label="{$dns_t.redirects|escape}">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col" class="dnsm-from">{$dns_t.redirect_from|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-to">{$dns_t.redirect_to|escape}</th>
                    <th role="columnheader" scope="col">{$dns_t.status|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            {foreach $redirects as $r}
                <tr role="row">
                    <td role="cell" data-label="{$dns_t.redirect_from|escape}" class="dnsm-mono">{$r.host|escape}</td>
                    <td role="cell" data-label="{$dns_t.redirect_to|escape}">{if $r.parked}{$dns_t.redirect_parked|escape}{else}<span class="dnsm-mono">{$r.target|escape}</span>{/if}</td>
                    <td role="cell" data-label="{$dns_t.status|escape}">{$r.state|escape}{if $r.help}<div class="dnsm-help">{$r.help|escape}</div>{/if}</td>
                    <td role="cell" class="dnsm-actions-cell">
                        <div class="dnsm-actions">
                            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}&amp;edit={$r.id|escape}#dnsm-redirect-title" aria-label="{$dns_t.redirect_edit_label|replace:':name':$r.host|escape}">{$dns_t.edit|escape}</a>
                            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirect-delete&amp;zone={$zone.id|escape}&amp;redirect={$r.id|escape}#dns-manager" aria-label="{$dns_t.redirect_delete_label|replace:':name':$r.host|escape}">{$dns_t.delete|escape}</a>
                        </div>
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {/if}

    {if $zone_live && !$error}
    <section class="dnsm-section" aria-labelledby="dnsm-redirect-title">
        <h3 id="dnsm-redirect-title">{if $form.id}{$dns_t.redirect_edit|replace:':name':$form.host|escape}{else}{$dns_t.redirect_add|escape}{/if}</h3>
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction={if $form.id}do-redirect-update{else}do-redirect-create{/if}#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="enc" value="&amp;&quot;">
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            {if $form.id}<input type="hidden" name="redirect_id" value="{$form.id|escape}">{/if}

            {if !$form.id}
                <div class="form-group">
                    <label for="dnsm-from">{$dns_t.name|escape}</label>
                    <input type="text" class="form-control" id="dnsm-from" name="name" value="{$form.name|escape}" maxlength="253" autocapitalize="none" spellcheck="false" autocomplete="off" aria-describedby="dnsm-from-help">
                    <p class="dnsm-help" id="dnsm-from-help">{$dns_t.name_help|replace:':name':$zone.name|escape} {$dns_t.example|escape} <span class="dnsm-mono">www</span></p>
                </div>
            {/if}
            {if !$form.parked}
                <div class="form-group">
                    <label for="dnsm-to">{$dns_t.redirect_target|escape}</label>
                    <input type="text" inputmode="url" class="form-control" id="dnsm-to" name="target" value="{$form.target|escape}" maxlength="2048" required autocapitalize="none" spellcheck="false" autocomplete="off" aria-describedby="dnsm-to-help">
                    <p class="dnsm-help" id="dnsm-to-help">{$dns_t.redirect_target_help|escape}</p>
                </div>
                <div class="form-group">
                    <label for="dnsm-code">{$dns_t.redirect_kind|escape}</label>
                    <select class="form-control custom-select" id="dnsm-code" name="code" aria-describedby="dnsm-code-help">
                        <option value="301"{if $form.code == 301} selected{/if}>{$dns_t.redirect_301|escape}</option>
                        <option value="302"{if $form.code == 302} selected{/if}>{$dns_t.redirect_302|escape}</option>
                        {if $form.code == 307}<option value="307"{if $form.code == 307} selected{/if}>{$dns_t.redirect_307|escape}</option>{/if}
                        {if $form.code == 308}<option value="308"{if $form.code == 308} selected{/if}>{$dns_t.redirect_308|escape}</option>{/if}
                    </select>
                    <p class="dnsm-help" id="dnsm-code-help">{$dns_t.redirect_kind_help|escape}</p>
                </div>
                <label class="dnsm-check"><input type="checkbox" name="keep_path" value="1"{if $form.keep_path} checked{/if}> <span>{$dns_t.redirect_keep_path|escape}</span></label>
                <label class="dnsm-check"><input type="checkbox" name="keep_query" value="1"{if $form.keep_query} checked{/if}> <span>{$dns_t.redirect_keep_query|escape}</span></label>
            {/if}
            {if $form.id}
                <label class="dnsm-check"><input type="checkbox" name="enabled" value="1"{if $form.enabled} checked{/if}> <span>{$dns_t.redirect_enabled|escape}</span></label>
            {else}
                <div class="alert alert-warning">{$dns_t.redirect_replaces|escape}</div>
            {/if}
            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{if $form.id}{$dns_t.redirect_save|escape}{else}{$dns_t.redirect_add|escape}{/if}</button>
                {if $form.id}<a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.cancel|escape}</a>{/if}
            </div>
        </form>
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

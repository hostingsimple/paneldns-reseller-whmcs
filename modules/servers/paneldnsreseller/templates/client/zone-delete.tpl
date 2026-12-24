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

    <h2>{$dns_t.delete_domain_title|replace:':name':$zone.name|escape}</h2>
    <p>{$dns_t.delete_domain_warning|replace:':name':$zone.name|escape}</p>
    <p>{$dns_t.delete_domain_download|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$zone.id|escape}">{$dns_t.download_current|escape}</a></p>

        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-delete#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            <div class="form-group">
                <label for="dnsm-confirm">{$dns_t.type_to_confirm|replace:':name':$zone.name|escape}</label>
                <input type="text" class="form-control" id="dnsm-confirm" name="confirm_name" value="{$typed|escape}" required maxlength="253"
                       autocapitalize="none" autocomplete="off" spellcheck="false">
            </div>
            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-danger">{$dns_t.delete_domain_button|escape}</button>
                <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.keep|escape}</a>
            </div>
        </form>

<script>{$ui_js nofilter}</script>
</div>

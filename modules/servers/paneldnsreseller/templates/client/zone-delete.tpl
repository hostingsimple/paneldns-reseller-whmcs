<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}"><span class="dnsm-i dnsm-i-home" aria-hidden="true"></span>{$dns_t.nav_service|escape}</a></li>
            <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-globe" aria-hidden="true"></span>{$dns_t.nav_domains|escape}</a></li>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.nav_import|escape}</a></li>
            <li class="dnsm-last"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=portal&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-out" aria-hidden="true"></span>{$dns_t.open_zone_portal|escape}</a></li>
        </ul>
    </nav>


    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}


    <div class="dnsm-narrow dnsm-panel">
    <h2 style="margin-bottom:14px">{$dns_t.delete_domain_title|replace:':name':$zone.name|escape}</h2>
    <div class="alert alert-danger">{$dns_t.delete_domain_warning|replace:':name':$zone.name|escape}</div>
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
    </div>

<script>{$ui_js nofilter}</script>
</div>

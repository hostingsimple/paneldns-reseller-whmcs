{* The service's overview: usage, nameservers and the way into the DNS pages. WHMCS prints
   it as module output, below its own billing details. *}
<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    <div class="dnsm-hero">
        <div class="dnsm-hero-top">
            <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>
            <div class="dnsm-hero-text">
                <div class="dnsm-title"><h3>{$dns_t.nav_label|escape}</h3></div>
                <p>{$dns_t.ov_intro|escape}</p>
            </div>
            {if !$service_suspended && $paneldns_status != 'suspended' && $paneldns_sub_client_id && $paneldns_can_manage}
                <div class="dnsm-actions">
                    {* PANEL-FIRST-01: the control panel first, the pages in WHMCS second. *}
                    <a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=sso">{$dns_t.open_portal|escape}<span class="dnsm-i dnsm-i-out" aria-hidden="true"></span></a>
                    <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-edit" aria-hidden="true"></span>{$dns_t.quick_edit|escape}</a>
                </div>
            {/if}
        </div>
    </div>

    {if $paneldns_notice}
        <div class="alert alert-info" role="status" tabindex="-1" data-dnsm-message>{$paneldns_notice|escape}</div>
    {/if}
    {if $paneldns_error}
        <div class="alert alert-danger" role="alert">
            <p>{$paneldns_error|escape}</p>
            {if $paneldns_quick_edit}
                <a class="btn btn-primary btn-sm" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-edit" aria-hidden="true"></span>{$dns_t.quick_edit|escape}</a>
            {/if}
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}#dns-manager"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{$dns_t.try_again|escape}</a>
        </div>
    {/if}

    {if $service_suspended}
        <div class="alert alert-warning">
            {if !$paneldns_notice}<p><strong>{$paneldns_manage_reason|escape}</strong></p>{/if}
            <p>{$dns_t.ov_unpaid|escape}</p>
            {if isset($unpaidInvoice) && $unpaidInvoice}
                <a class="btn btn-primary" href="viewinvoice.php?id={$unpaidInvoice|escape}">{$dns_t.ov_pay|escape}</a>
            {else}
                <a class="btn btn-default" href="clientarea.php?action=invoices">{$dns_t.ov_invoices|escape}</a>
            {/if}
        </div>
    {elseif $paneldns_status == 'suspended'}
        <div class="alert alert-warning">{$dns_t.ov_paused|escape}</div>
    {elseif $paneldns_sub_client_id && $paneldns_can_manage}
    {elseif $paneldns_manage_reason && !$paneldns_notice}
        {* WHMCS-PERM-01: no DNS buttons for a user who may not manage DNS. *}
        <div class="alert alert-info">{$paneldns_manage_reason|escape}</div>
    {elseif !$paneldns_error && !$paneldns_sub_client_id}
        <div class="alert alert-info">{$dns_t.not_ready|escape}</div>
    {/if}

    {if $paneldns_zones_health}
        <section class="dnsm-section" aria-labelledby="dnsm-issues">
            <div class="dnsm-head"><h3 id="dnsm-issues">{$dns_t.ov_issues|escape}</h3></div>
            <ul class="dnsm-list">
            {foreach $paneldns_zones_health as $zone}
                <li><div class="dnsm-grow"><strong>{$zone.name|escape}</strong><p class="dnsm-help">{$zone.help|escape}</p></div>
                    <span class="dnsm-pill" data-s="{$zone.tone|escape}">{$zone.label|escape}</span></li>
            {/foreach}
            </ul>
        </section>
    {/if}

    {if $paneldns_usage || $paneldns_nameservers}
    <div class="dnsm-cols dnsm-section">
        {* NS-01: shown even when the live data is missing, so customers know where to point domains. *}
        {if $paneldns_nameservers}
            <section class="dnsm-panel" aria-labelledby="dnsm-nameservers">
                <div class="dnsm-ph"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-server"></span></span><h3 id="dnsm-nameservers">{$dns_t.nameservers|escape}</h3></div>
                <p>{$dns_t.ov_ns_help|escape}</p>
                <ul class="dnsm-ns dnsm-mono">
                    {foreach $paneldns_nameservers as $ns}<li><span>{$ns|escape}</span></li>{/foreach}
                </ul>
            </section>
        {/if}
        {if $paneldns_usage}
            {* RECORD-LIMIT-01: the record count is over all domains, the limit is per domain. *}
            <section class="dnsm-panel" aria-labelledby="dnsm-usage">
                <div class="dnsm-ph"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-layers"></span></span><h3 id="dnsm-usage">{$dns_t.nav_domains|escape}</h3></div>
                <p class="dnsm-use"><strong>{if $paneldns_limits.zones > 0}{$dns_t.domains_used_of|replace:':used':$paneldns_usage.zones|replace:':limit':$paneldns_limits.zones|escape}{else}{$dns_t.domains_used|replace:':used':$paneldns_usage.zones|escape}{/if}</strong></p>
                {if $paneldns_limits.zones > 0}<progress max="{$paneldns_limits.zones|escape}" value="{$paneldns_usage.zones|escape}"{if $paneldns_usage.zones >= $paneldns_limits.zones} data-s="warn"{/if} aria-hidden="true"></progress>{/if}
                <p class="dnsm-help" style="margin-top:14px">{$dns_t.records_total|replace:':count':$paneldns_usage.records|escape}{if $paneldns_limits.records > 0} {$dns_t.records_per_domain|replace:':limit':$paneldns_limits.records|escape}{/if}</p>
                {if $paneldns_limits.zones > 0 && $paneldns_usage.zones >= $paneldns_limits.zones && isset($packagesupgrade) && $packagesupgrade}
                    <a class="btn btn-default btn-sm" style="margin-top:14px" href="upgrade.php?type=package&amp;id={$serviceid|escape}"><span class="dnsm-i dnsm-i-plus" aria-hidden="true"></span>{$dns_t.upgrade|escape}</a>
                {/if}
            </section>
        {/if}
    </div>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

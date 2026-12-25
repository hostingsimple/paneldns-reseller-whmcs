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

    <div class="dnsm-hero dnsm-hero-z">
        <div class="dnsm-hero-top">
            <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>
            <div class="dnsm-hero-text">
                <div class="dnsm-title"><strong>{$zone.name|escape}</strong>{if $zone_head.label}<span class="dnsm-pill" data-s="{$zone_head.tone|escape}">{$zone_head.label|escape}</span>{/if}</div>
            </div>
        </div>
        <nav class="dnsm-tabs" aria-label="{$zone.name|escape}">
            <ul>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-list" aria-hidden="true"></span>{$dns_t.records|escape}</a></li>
                <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span>{$dns_t.nameservers|escape}</a></li>
                {if $zone_head.live}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span>{$dns_t.email_service|escape}</a></li>{/if}
                {* Only what this PanelDNS and the reseller's plan have. *}
                {if $zone_head.redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
    </div>


    <h2>{$dns_t.ns_title|replace:':name':$zone.name|escape}</h2>
    {if !$zone_live}
        <div class="alert alert-warning" style="margin-top:14px">{$dns_t.ns_not_live|escape}</div>
    {else}
        {* The question every customer has, answered in one place. *}
        <section class="dnsm-verdict" style="margin:14px 0 24px" data-s="{if $check}{if $check.state == 'here'}ok{elseif $check.state == 'partly'}warn{elseif $check.state == 'elsewhere'}warn{else}mute{/if}{else}mute{/if}" aria-labelledby="dnsm-check">
            <span class="dnsm-i {if $check}{if $check.state == 'here'}dnsm-i-check{elseif $check.state == 'partly'}dnsm-i-alert{elseif $check.state == 'elsewhere'}dnsm-i-clock{else}dnsm-i-ask{/if}{else}dnsm-i-ask{/if}" aria-hidden="true"></span>
            <div>
            <h3 id="dnsm-check">{$dns_t.ns_check_title|escape}</h3>
            {if $check}
                <div role="status">
                {if $check.state == 'here'}
                    <p class="dnsm-say">{$dns_t.ns_here|escape}</p>
                {elseif $check.state == 'partly'}
                    <p class="dnsm-say">{$dns_t.ns_partly|escape}</p>
                {elseif $check.state == 'elsewhere'}
                    <p class="dnsm-say">{$dns_t.ns_elsewhere|escape}</p>
                {else}
                    <p class="dnsm-say">{$dns_t.ns_unknown|escape}</p>
                {/if}
                {if $check.seen|@count > 0}<p id="dnsm-seen" style="margin:12px 0 0">{$dns_t.ns_seen|escape}</p><ul class="dnsm-ns dnsm-mono" aria-labelledby="dnsm-seen">{foreach $check.seen as $ns}<li>{$ns|escape}</li>{/foreach}</ul>{/if}
                <p class="dnsm-help" style="margin-top:8px">{$dns_t.checked_on|replace:':when':$check.when|escape}</p>
                </div>
            {/if}
            {if $can_look}
            <form method="post" style="margin-top:14px" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-ns-check#dns-manager">
                <input type="hidden" name="csrf" value="{$csrf|escape}">
                {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <button type="submit" class="btn btn-default btn-sm"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{if $check}{$dns_t.check_again|escape}{else}{$dns_t.check_now|escape}{/if}</button>
            </form>
            {else}
                <p style="margin:12px 0 0">{$dns_t.ns_cannot_check|escape}</p>
            {/if}
            </div>
        </section>

        <p class="dnsm-intro" style="margin:24px 0 12px">{$dns_t.ns_about|escape}</p>
        <div class="dnsm-tight dnsm-panel"><ul class="dnsm-ns dnsm-mono">{foreach $new_ns as $ns}<li><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span><span>{$ns|escape}</span></li>{/foreach}</ul></div>

        <section class="dnsm-section" aria-labelledby="dnsm-change">
            <div class="dnsm-head"><h3 id="dnsm-change">{$dns_t.ns_change|escape}</h3></div>
            {if $can && $is_set}
                <div class="alert alert-success">{$dns_t.ns_is_set|escape}</div>
            {else}
                {if $is_empty}
                    <div class="alert alert-danger">{$dns_t.ns_empty|escape} <a class="alert-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.copy_records|escape}</a></div>
                {else}
                    <div class="alert alert-warning">{$dns_t.ns_last|escape} <a class="alert-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.copy_records|escape}</a></div>
                {/if}
                {if $can}
                    <table class="table" role="table" aria-labelledby="dnsm-change">
                        <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col" style="width:50%">{$dns_t.now|escape}</th><th role="columnheader" scope="col">{$dns_t.after|escape}</th></tr></thead>
                        <tbody role="rowgroup"><tr role="row">
                            <td role="cell" data-label="{$dns_t.now|escape}" class="dnsm-mono dnsm-dim">{foreach $old_ns as $ns}<div>{$ns|escape}</div>{/foreach}</td>
                            <td role="cell" data-label="{$dns_t.after|escape}" class="dnsm-mono"><div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><div class="dnsm-host">{foreach $new_ns as $ns}<div>{$ns|escape}</div>{/foreach}</div></div></td>
                        </tr></tbody>
                    </table>
                    <form method="post" style="margin-top:20px" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-nameservers#dns-manager">
                        <input type="hidden" name="csrf" value="{$csrf|escape}">
                        {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                        <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                        <input type="hidden" name="plan" value="{$plan|escape}">
                        <p>{$dns_t.ns_dnssec|escape}</p>
                        <label class="dnsm-check">
                            <input type="checkbox" name="ds_ok" value="1" required>
                            <span>{$dns_t.ns_dnssec_ok|escape}</span>
                        </label>
                        <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.ns_button|replace:':name':$zone.name|escape}</button></div>
                    </form>
                {else}
                    <p>{$why|escape}</p>
                    <p>{$dns_t.ns_by_hand|escape}</p>
                {/if}
            {/if}
        </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

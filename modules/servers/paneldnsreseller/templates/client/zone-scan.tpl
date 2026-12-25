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
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span>{$dns_t.nameservers|escape}</a></li>
                {if $zone_head.live}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span>{$dns_t.email_service|escape}</a></li>{/if}
                {* Only what this PanelDNS and the reseller's plan have. *}
                {if $zone_head.redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
    </div>

    <h2>{$dns_t.scan_title|replace:':name':$zone.name|escape}</h2>
    <p class="dnsm-intro">{$dns_t.scan_about|escape}</p>
    <ul class="dnsm-facts"><li><span class="dnsm-i dnsm-i-info" aria-hidden="true"></span><span>{$dns_t.scan_not_all|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.scan_import|escape}</a></span></li></ul>

    {if !$can_look}
        <div class="alert alert-warning">{$dns_t.scan_cannot|escape}</div>
    {else}
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            <button type="submit" class="btn {if $scanned}btn-default{else}btn-primary{/if}"><span class="dnsm-i dnsm-i-search" aria-hidden="true"></span>{if $scanned}{$dns_t.scan_again|escape}{else}{$dns_t.scan_start|escape}{/if}</button>
            <p class="dnsm-help">{$dns_t.scan_takes|escape}</p>
        </form>
    {/if}

    {if $scanned}
    <section class="dnsm-section" aria-labelledby="dnsm-found">
        <div class="dnsm-head"><h3 id="dnsm-found">{$dns_t.scan_found|escape}</h3></div>
        {if $rows|@count == 0}
            <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-search"></span></span><p>{if $answered}{$dns_t.scan_none|escape}{else}{$dns_t.scan_no_answer|escape}{/if}</p></div>
        {else}
            {if !$complete}<div class="alert alert-warning">{$dns_t.scan_incomplete|escape}</div>{/if}
            <p>{$dns_t.scan_proxy|escape}</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan-add#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <table class="table dnsm-rows" role="table" aria-labelledby="dnsm-found">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">{$dns_t.add|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.type|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-w-host">{$dns_t.name|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $rows as $r}
                        <tr role="row">
                            <td role="cell" data-label="{$dns_t.add|escape}">
                                {if $r.state == 'new' || $r.state == 'differs'}
                                    <input type="checkbox" name="pick[]" value="{$r.id|escape}"{if $r.state == 'new'} checked{/if} aria-label="{$dns_t.add_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}">
                                {else}<span class="dnsm-dim">{$dns_t.no|escape}</span>{/if}
                            </td>
                            <td role="cell" data-label="{$dns_t.type|escape}" data-plain><span class="dnsm-type" data-t="{$r.type|escape}">{$r.type|escape}</span></td>
                            <td role="cell" data-label="{$dns_t.name|escape}" data-plain class="dnsm-mono">{if isset($r.sub) && $r.sub != ''}<span class="dnsm-host">{$r.sub|escape}</span><wbr><span class="dnsm-dim">.{$zone.name|escape}</span>{else}<span class="dnsm-host">{$r.host|escape}</span>{/if}</td>
                            <td role="cell" data-label="{$dns_t.value|escape}" data-plain><div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><div><span class="dnsm-mono">{$r.content|escape}</span>
                                {if $r.type == 'MX' || $r.type == 'SRV'}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$r.priority|escape}</div>{/if}
                                {if $r.why}<div class="dnsm-help">{$r.why|escape}</div>{/if}</div></div>
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                {if $ready > 0}
                    <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.scan_add_ticked|escape}</button></div>
                {else}
                    <p style="margin-top:20px">{$dns_t.scan_complete|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.ns_change|escape}</a></p>
                {/if}
            </form>
        {/if}
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

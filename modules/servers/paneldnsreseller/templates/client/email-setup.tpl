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
                {if $zone_head.live}<li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span>{$dns_t.email_service|escape}</a></li>{/if}
                {* Only what this PanelDNS and the reseller's plan have. *}
                {if $zone_head.redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
    </div>

    <h2>{$dns_t.email_title|replace:':name':$zone.name|escape}</h2>
    <p class="dnsm-intro">{$dns_t.email_intro|escape}</p>
    <form method="get" action="clientarea.php#dns-manager">
        <input type="hidden" name="action" value="productdetails">
        <input type="hidden" name="id" value="{$service_id|escape}">
        <input type="hidden" name="customAction" value="email">
        <input type="hidden" name="zone" value="{$zone.id|escape}">
        <fieldset>
            <legend>{$dns_t.email_service|escape}</legend>
            <div class="dnsm-picks">
            {foreach $mail_services as $key => $name}
                <label class="dnsm-pick"><input type="radio" name="dnsmail" value="{$key|escape}"{if $key == $mail} checked{/if} required> <span>{$name|escape}</span><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span></label>
            {/foreach}
            </div>
        </fieldset>
        {* dns.js shows this only while Microsoft 365 is chosen. *}
        <div class="form-group dnsm-narrow" data-dnsm-mail="microsoft">
            <label for="dnsm-mx">{$dns_t.email_mx|escape}</label>
            <input type="text" class="form-control" id="dnsm-mx" name="dnsmx" value="{$mx|escape}" maxlength="253" autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-mx-help">
            <p class="dnsm-help" id="dnsm-mx-help">{$dns_t.email_mx_help|escape}</p>
        </div>
        <button type="submit" class="btn {if $plan}btn-default{else}btn-primary{/if}">{$dns_t.email_show|escape}</button>
    </form>

    {if $error}
        <div class="alert alert-danger" style="margin-top:20px" role="alert">{$error|escape}</div>
    {elseif $mail == 'microsoft' && !$plan}
        <div class="alert alert-info" style="margin-top:20px" role="status">{$dns_t.email_need_mx|escape}</div>
    {/if}

    {if $plan}
    <section class="dnsm-section" aria-labelledby="dnsm-plan">
        <div class="dnsm-head"><h3 id="dnsm-plan">{$dns_t.email_changes|replace:':service':$label|escape}</h3></div>
        {foreach $plan.problems as $p}<div class="alert alert-warning">{$p|escape}</div>{/foreach}
        {if $plan.already|@count > 0}<ul class="dnsm-facts">{foreach $plan.already as $a}<li><span class="dnsm-i dnsm-i-check" aria-hidden="true"></span><span>{$a|escape}</span></li>{/foreach}</ul>{/if}
        {if $plan.changes|@count == 0}
            <div class="alert alert-success">{$dns_t.email_nothing|escape}</div>
        {else}
            <table class="table dnsm-rows" role="table" aria-labelledby="dnsm-plan">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">{$dns_t.change|escape}</th>
                        <th role="columnheader" scope="col">{$dns_t.type|escape}</th>
                        <th role="columnheader" scope="col">{$dns_t.name|escape}</th>
                        <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                {foreach $plan.changes as $c}
                    <tr role="row">
                        <td role="cell" data-label="{$dns_t.change|escape}" data-plain><span class="dnsm-do" data-s="{if $c.do == 'add'}ok{elseif $c.do == 'change'}warn{else}bad{/if}"><span class="dnsm-i {if $c.do == 'add'}dnsm-i-added{elseif $c.do == 'change'}dnsm-i-sync{else}dnsm-i-minus{/if}" aria-hidden="true"></span>{if $c.do == 'add'}{$dns_t.add|escape}{elseif $c.do == 'change'}{$dns_t.change|escape}{else}{$dns_t.delete|escape}{/if}</span></td>
                        <td role="cell" data-label="{$dns_t.type|escape}" data-plain><span class="dnsm-type" data-t="{$c.type|escape}">{$c.type|escape}</span></td>
                        <td role="cell" data-label="{$dns_t.name|escape}" data-plain class="dnsm-mono">{if $c.name != '@'}<span class="dnsm-host">{$c.name|escape}</span><span class="dnsm-dim">.{$zone.name|escape}</span>{else}<span class="dnsm-host">{$zone.name|escape}</span>{/if}</td>
                        <td role="cell" data-label="{$dns_t.value|escape}" data-plain><div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><div><span class="dnsm-mono">{$c.content|escape}</span>
                            {if $c.type == 'MX'}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.priority|escape}</div>{/if}
                            {if $c.old}<div class="dnsm-help">{$dns_t.now_is|escape} <span class="dnsm-mono">{$c.old|escape}</span></div>{/if}</div></div>
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-email#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <input type="hidden" name="enc" value="&amp;&quot;">
                <input type="hidden" name="mail" value="{$mail|escape}">
                <input type="hidden" name="mx" value="{$mx|escape}">
                <input type="hidden" name="plan" value="{$plan.hash|escape}">
                {if $plan.replaces}
                    <label class="dnsm-check" style="margin-top:20px">
                        <input type="checkbox" name="replace_ok" value="1" required>
                        <span>{$dns_t.email_confirm|replace:':service':$label|escape}</span>
                    </label>
                {/if}
                <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.email_button|escape}</button></div>
            </form>
        {/if}
        <ul class="dnsm-facts" style="margin-top:20px"><li><span class="dnsm-i dnsm-i-info" aria-hidden="true"></span><span>{$dns_t.email_more|replace:':service':$label|escape}</span></li></ul>
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

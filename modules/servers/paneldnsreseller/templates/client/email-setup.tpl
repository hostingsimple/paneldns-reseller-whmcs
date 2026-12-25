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
    <h2>{$dns_t.email_title|replace:':name':$zone.name|escape}</h2>
    <p>{$dns_t.email_intro|escape}</p>
    <form method="get" action="clientarea.php#dns-manager">
        <input type="hidden" name="action" value="productdetails">
        <input type="hidden" name="id" value="{$service_id|escape}">
        <input type="hidden" name="customAction" value="email">
        <input type="hidden" name="zone" value="{$zone.id|escape}">
        <fieldset class="dnsm-choice">
            <legend>{$dns_t.email_service|escape}</legend>
            {foreach $mail_services as $key => $name}
                <label class="dnsm-check"><input type="radio" name="dnsmail" value="{$key|escape}"{if $key == $mail} checked{/if} required> <span>{$name|escape}</span></label>
            {/foreach}
        </fieldset>
        {* dns.js shows this only while Microsoft 365 is chosen. *}
        <div class="form-group" data-dnsm-mail="microsoft">
            <label for="dnsm-mx">{$dns_t.email_mx|escape}</label>
            <input type="text" class="form-control" id="dnsm-mx" name="dnsmx" value="{$mx|escape}" maxlength="253" autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-mx-help">
            <p class="dnsm-help" id="dnsm-mx-help">{$dns_t.email_mx_help|escape}</p>
        </div>
        <button type="submit" class="btn {if $plan}btn-default{else}btn-primary{/if}">{$dns_t.email_show|escape}</button>
    </form>

    {if $error}
        <div class="alert alert-danger" role="alert">{$error|escape}</div>
    {elseif $mail == 'microsoft' && !$plan}
        <div class="alert alert-info" role="status">{$dns_t.email_need_mx|escape}</div>
    {/if}

    {if $plan}
    <section class="dnsm-section" aria-labelledby="dnsm-plan">
        <h3 id="dnsm-plan">{$dns_t.email_changes|replace:':service':$label|escape}</h3>
        {foreach $plan.problems as $p}<div class="alert alert-warning">{$p|escape}</div>{/foreach}
        {if $plan.already|@count > 0}<ul>{foreach $plan.already as $a}<li>{$a|escape}</li>{/foreach}</ul>{/if}
        {if $plan.changes|@count == 0}
            <p>{$dns_t.email_nothing|escape}</p>
        {else}
            <table class="table" role="table" aria-labelledby="dnsm-plan">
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
                        <td role="cell" data-label="{$dns_t.change|escape}"><strong>{if $c.do == 'add'}{$dns_t.add|escape}{elseif $c.do == 'change'}{$dns_t.change|escape}{else}{$dns_t.delete|escape}{/if}</strong></td>
                        <td role="cell" data-label="{$dns_t.type|escape}">{$c.type|escape}</td>
                        <td role="cell" data-label="{$dns_t.name|escape}" class="dnsm-mono">{if $c.name != '@'}{$c.name|escape}.{/if}{$zone.name|escape}</td>
                        <td role="cell" data-label="{$dns_t.value|escape}"><span class="dnsm-mono">{$c.content|escape}</span>
                            {if $c.type == 'MX'}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.priority|escape}</div>{/if}
                            {if $c.old}<div class="dnsm-help">{$dns_t.now_is|escape} <span class="dnsm-mono">{$c.old|escape}</span></div>{/if}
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
                    <label class="dnsm-check">
                        <input type="checkbox" name="replace_ok" value="1" required>
                        <span>{$dns_t.email_confirm|replace:':service':$label|escape}</span>
                    </label>
                {/if}
                <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.email_button|escape}</button></div>
            </form>
        {/if}
        <p>{$dns_t.email_more|replace:':service':$label|escape}</p>
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="DNS">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">Service</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Domains</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">Import</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">Back to {$zone.name|escape}</a></p>
    <h2>Set up email for {$zone.name|escape}</h2>
    <p>Choose your email service. You see every change before it is made.</p>
    <form method="get" action="clientarea.php#dns-manager">
        <input type="hidden" name="action" value="productdetails">
        <input type="hidden" name="id" value="{$service_id|escape}">
        <input type="hidden" name="customAction" value="email">
        <input type="hidden" name="zone" value="{$zone.id|escape}">
        <fieldset class="dnsm-choice">
            <legend>Email service</legend>
            {foreach $mail_services as $key => $name}
                <label class="dnsm-check"><input type="radio" name="dnsmail" value="{$key|escape}"{if $key == $mail} checked{/if} required> <span>{$name|escape}</span></label>
            {/foreach}
        </fieldset>
        <div class="form-group">
            <label for="dnsm-mx">Your Microsoft 365 mail server name (only for Microsoft 365)</label>
            <input type="text" class="form-control" id="dnsm-mx" name="dnsmx" value="{$mx|escape}" maxlength="253" autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-mx-help">
            <p class="dnsm-help" id="dnsm-mx-help">In the Microsoft 365 admin center, open Settings, then Domains, choose your domain and look for the MX record. It ends in mail.protection.outlook.com or mx.microsoft.</p>
        </div>
        <button type="submit" class="btn {if $plan}btn-default{else}btn-primary{/if}">Show the changes</button>
    </form>

    {if $error}
        <div class="alert alert-danger" role="alert">{$error|escape}</div>
    {elseif $mail == 'microsoft' && !$plan}
        <div class="alert alert-info" role="status">Enter your Microsoft 365 mail server name first. It is different for every customer.</div>
    {/if}

    {if $plan}
    <section class="dnsm-section" aria-labelledby="dnsm-plan">
        <h3 id="dnsm-plan">Changes for {$label|escape}</h3>
        {foreach $plan.problems as $p}<div class="alert alert-warning">{$p|escape}</div>{/foreach}
        {if $plan.already|@count > 0}<ul>{foreach $plan.already as $a}<li>{$a|escape}</li>{/foreach}</ul>{/if}
        {if $plan.changes|@count == 0}
            <p>There is nothing to change here.</p>
        {else}
            <table class="table" role="table" aria-labelledby="dnsm-plan">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">Change</th>
                        <th role="columnheader" scope="col">Type</th>
                        <th role="columnheader" scope="col">Name</th>
                        <th role="columnheader" scope="col">Value</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                {foreach $plan.changes as $c}
                    <tr role="row">
                        <td role="cell" data-label="Change"><strong>{if $c.do == 'add'}Add{elseif $c.do == 'change'}Change{else}Delete{/if}</strong></td>
                        <td role="cell" data-label="Type">{$c.type|escape}</td>
                        <td role="cell" data-label="Name" class="dnsm-mono">{if $c.name != '@'}{$c.name|escape}.{/if}{$zone.name|escape}</td>
                        <td role="cell" data-label="Value"><span class="dnsm-mono">{$c.content|escape}</span>
                            {if $c.type == 'MX'}<div class="dnsm-help">Priority {$c.priority|escape}</div>{/if}
                            {if $c.old}<div class="dnsm-help">Now: <span class="dnsm-mono">{$c.old|escape}</span></div>{/if}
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
                        <span>Delete the old records in this list. New email then goes to {$label|escape}, so my mailboxes there are ready.</span>
                    </label>
                {/if}
                <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">Make these changes</button></div>
            </form>
        {/if}
        <p>{$label|escape} also gives you a personal record to prove that the domain is yours, and one that signs your email (DKIM). Copy those from its admin page and add them to your records.</p>
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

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

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.all_domains|escape}</a></p>
    <div class="dnsm-head">
        <h2>{$zone.name|escape}</h2>
        <div class="dnsm-actions">
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$zone.id|escape}">{$dns_t.download_records|escape}</a>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.import|escape}</a>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.delete_domain|escape}</a>
        </div>
    </div>

    {if !$zone_live}
        <div class="alert alert-warning">{$dns_t.zone_not_live|escape}</div>
    {elseif $nameservers|@count > 0}
        {* NS-CARD-01: where to point this domain, without going back to the overview. *}
        {if $ns_check && $ns_check.state == 'here'}
            <p>{$dns_t.points_here|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.see_nameservers|escape}</a></p>
        {else}
            <p>{$dns_t.works_once|escape}</p>
            <ul class="dnsm-ns dnsm-mono">
                {foreach $nameservers as $ns}<li>{$ns|escape}</li>{/foreach}
            </ul>
            {* The order that avoids an outage: copy first, then change the nameservers. *}
            <ol class="dnsm-steps">
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_copy|escape}</a></li>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_nameservers|escape}</a></li>
            </ol>
        {/if}
    {/if}
    <ul class="dnsm-links">
        {if $zone_live}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.email_link|escape}</a></li>{/if}
        {* Only what this PanelDNS and the reseller's plan have. *}
        {if $has_redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.redirects|escape}</a></li>{/if}
        {if $has_history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.history|escape}</a></li>{/if}
        <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=portal&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.open_zone_portal|escape}</a></li>
    </ul>
    {foreach $certificates as $c}
        {if $c.bad}<div class="alert alert-warning">{$c.text|escape}</div>{else}<p class="dnsm-help">{$c.text|escape}</p>{/if}
    {/foreach}
    {if $lookups}<p class="dnsm-help">{$lookups|escape}</p>{/if}

    <section class="dnsm-section" aria-labelledby="dnsm-form-title">
        <h3 id="dnsm-form-title">{if $form.record_id}{$dns_t.edit_record|escape}{else}{$dns_t.add_record_title|escape}{/if}</h3>
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction={if $form.record_id}do-record-update{else}do-record-create{/if}#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="enc" value="&amp;&quot;">
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            {if $form.record_id}<input type="hidden" name="record_id" value="{$form.record_id|escape}">{/if}

            <div class="dnsm-fields">
                <div>
                    <label for="dnsm-type">{$dns_t.type|escape}</label>
                    {if $form.type_fixed}
                        {* RECORD-LOCK-01: a type this form does not offer keeps its type. *}
                        <input type="text" class="form-control" id="dnsm-type" name="type" value="{$form.type|escape}" readonly>
                    {else}
                        <select class="form-control custom-select" id="dnsm-type" name="type" aria-describedby="dnsm-type-help">
                            {foreach $types as $type => $help}
                                <option value="{$type|escape}" data-help="{$help|escape}" data-example="{$examples.$type|escape}" data-label="{$labels.$type|escape}" data-name="{$names.$type|escape}"{if $type == $form.type} selected{/if}>{$type|escape}</option>
                            {/foreach}
                        </select>
                        <noscript><button type="submit" class="btn btn-default btn-sm" name="show_fields" value="1" formnovalidate>{$dns_t.show_fields|escape}</button></noscript>
                    {/if}
                </div>
                <div>
                    <label for="dnsm-name">{$dns_t.name|escape}</label>
                    <input type="text" class="form-control" id="dnsm-name" name="name" value="{$form.name|escape}" maxlength="253"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-name-help">
                    <p class="dnsm-help" id="dnsm-name-help">{$dns_t.example|escape} <span class="dnsm-mono" id="dnsm-name-example">{if $form.type_fixed}www{else}{$names[$form.type]|escape}{/if}</span> {$dns_t.name_help|replace:':name':$zone.name|escape}</p>
                </div>
                <div id="dnsm-value-field"{if $form.is_guided} hidden{/if}>
                    <label for="dnsm-value" id="dnsm-value-label">{if $form.type_fixed}{$dns_t.value|escape}{else}{$labels[$form.type]|escape}{/if}</label>
                    <input type="text" class="form-control" id="dnsm-value" name="content" value="{$form.content|escape}" required{if $form.is_guided} disabled{/if} maxlength="4096"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-value-help">
                    <p class="dnsm-help" id="dnsm-value-help">{if $form.type_fixed}{$dns_t.fixed_help|escape}{else}{$dns_t.example|escape} <span class="dnsm-mono" id="dnsm-example">{$examples[$form.type]|escape}</span>{/if}</p>
                </div>
                {if !$form.type_fixed}
                    <p class="dnsm-help dnsm-wide" id="dnsm-type-help">{$types[$form.type]|escape}</p>
                    {* RECORD-FORM-01: SRV, CAA, TLSA and SSHFP have a field per part. *}
                    {foreach $guided as $g}
                        <fieldset class="dnsm-wide" data-dnsm-parts="{$g.type|escape}"{if !$g.on} hidden disabled{/if}>
                            <legend>{$dns_t.type_settings|replace:':type':$g.type|escape}</legend>
                            <div class="dnsm-parts">
                            {foreach $g.fields as $f}
                                <div>
                                    <label for="dnsm-{$f.name|escape}">{$f.label|escape}</label>
                                    {if $f.options}
                                        <select class="form-control custom-select" id="dnsm-{$f.name|escape}" name="{$f.name|escape}">
                                            {foreach $f.options as $o}<option value="{$o.value|escape}"{if $o.selected} selected{/if}>{$o.label|escape}</option>{/foreach}
                                        </select>
                                    {else}
                                        <input type="text" class="form-control" id="dnsm-{$f.name|escape}" name="{$f.name|escape}" value="{$f.value|escape}" maxlength="1024"
                                               autocapitalize="none" autocomplete="off" spellcheck="false"{if $f.help} aria-describedby="dnsm-{$f.name|escape}-help"{/if}>
                                    {/if}
                                    {if $f.help}<p class="dnsm-help" id="dnsm-{$f.name|escape}-help">{$f.help|escape}</p>{/if}
                                </div>
                            {/foreach}
                            </div>
                            <details{if $g.raw} open{/if}>
                                <summary>{$dns_t.one_line|escape}</summary>
                                <label for="dnsm-raw-{$g.type|escape}">{$dns_t.whole_value|escape}</label>
                                <input type="text" class="form-control" id="dnsm-raw-{$g.type|escape}" name="raw_content" value="{$g.raw|escape}" maxlength="4096"
                                       autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-raw-{$g.type|escape}-help">
                                <p class="dnsm-help" id="dnsm-raw-{$g.type|escape}-help">{$dns_t.one_line_help|escape} {$dns_t.example|escape} <span class="dnsm-mono">{$g.example|escape}</span></p>
                            </details>
                        </fieldset>
                    {/foreach}
                    <div id="dnsm-priority-field">
                        <label for="dnsm-priority">{$dns_t.priority|escape}</label>
                        <input type="number" class="form-control" id="dnsm-priority" name="priority" value="{$form.priority|escape}" min="0" max="65535" inputmode="numeric" aria-describedby="dnsm-priority-help">
                        <p class="dnsm-help" id="dnsm-priority-help">{$dns_t.priority_help|escape}</p>
                    </div>
                {/if}
                {* RECORD-NOTE-01: only when PanelDNS keeps notes; the customer and the reseller share them. *}
                {if $show_notes}
                    <div class="dnsm-wide">
                        <label for="dnsm-note">{$dns_t.note_label|escape}</label>
                        <input type="text" class="form-control" id="dnsm-note" name="note" value="{$form.note|escape}" maxlength="500" aria-describedby="dnsm-note-help">
                        <p class="dnsm-help" id="dnsm-note-help">{$dns_t.note_help|escape}</p>
                    </div>
                {/if}
            </div>

            <details{if $form.ttl != '3600'} open{/if}>
                <summary>{$dns_t.advanced|escape}</summary>
                <div class="form-group">
                    <label for="dnsm-ttl">{$dns_t.ttl_label|escape}</label>
                    <input type="number" class="form-control" id="dnsm-ttl" name="ttl" value="{$form.ttl|escape}" min="60" max="86400" inputmode="numeric" aria-describedby="dnsm-ttl-help">
                    <p class="dnsm-help" id="dnsm-ttl-help">{$dns_t.ttl_help|escape}</p>
                </div>
            </details>

            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{if $form.record_id}{$dns_t.save_record|escape}{else}{$dns_t.add_record|escape}{/if}</button>
                {if $form.record_id}<a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.cancel|escape}</a>{/if}
            </div>
            <p class="dnsm-help">{$dns_t.takes_hours|escape}</p>
        </form>
    </section>

    <section class="dnsm-section" aria-labelledby="dnsm-records-title">
        <h3 id="dnsm-records-title">{$dns_t.records|escape}</h3>
        {if $error}
            <div class="alert alert-danger" role="alert">
                <p>{$error|escape}</p>
                <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.try_again|escape}</a>
            </div>
        {else}
            <p>{if $records_limit > 0}{$dns_t.used_of|replace:':used':$records_total|replace:':limit':$records_limit|escape}{else}{$dns_t.total|replace:':count':$records_total|escape}{/if}</p>
            {* SEARCH-01: a plain GET form, so it works without JavaScript. *}
            {if $show_search}
                <form method="get" action="clientarea.php#dns-manager" role="search" class="dnsm-search">
                    <input type="hidden" name="action" value="productdetails">
                    <input type="hidden" name="id" value="{$service_id|escape}">
                    <input type="hidden" name="customAction" value="records">
                    <input type="hidden" name="zone" value="{$zone.id|escape}">
                    <div class="dnsm-search-text">
                        <label for="dnsm-q">{$dns_t.find_record|escape}</label>
                        <input type="search" class="form-control" id="dnsm-q" name="dnsq" value="{$dns_search|escape}" maxlength="100" autocapitalize="none" spellcheck="false">
                    </div>
                    <div>
                        <label for="dnsm-kind">{$dns_t.type|escape}</label>
                        <select class="form-control custom-select" id="dnsm-kind" name="dnstype">
                            <option value="">{$dns_t.all|escape}</option>
                            {foreach $kinds as $k}<option value="{$k|escape}"{if $k == $kind} selected{/if}>{$k|escape}</option>{/foreach}
                        </select>
                    </div>
                    <button type="submit" class="btn btn-default">{$dns_t.search|escape}</button>
                </form>
                {if $dns_search || $kind}
                    <p role="status">{if $found == 1}{$dns_t.one_record_found|escape}{else}{$dns_t.records_found|replace:':count':$found|escape}{/if} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dnsm-records-title">{$dns_t.show_all|escape}</a></p>
                {/if}
            {/if}
            {if $records|@count == 0}
                <p>{if $records_total == 0}{$dns_t.no_records|escape}{else}{$dns_t.no_records_here|escape}{/if}</p>
            {else}
                <table class="table" role="table" aria-labelledby="dnsm-records-title">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">{$dns_t.type|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-name">{$dns_t.name|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $records as $r}
                        <tr role="row">
                            <td role="cell" data-label="{$dns_t.type|escape}">{$r.type|escape}</td>
                            <td role="cell" data-label="{$dns_t.name|escape}" class="dnsm-mono">{$r.host|escape}</td>
                            <td role="cell" data-label="{$dns_t.value|escape}"><span class="dnsm-mono">{$r.content|escape}</span>{if $r.shows_priority}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$r.priority|escape}</div>{/if}{if $r.note}<div class="dnsm-help">{$dns_t.note_is|replace:':note':$r.note|escape}</div>{/if}</td>
                            <td role="cell" class="dnsm-actions-cell">
                                {if $r.lock}
                                    <span class="dnsm-help">{$r.lock|escape}</span>
                                {else}
                                    <div class="dnsm-actions">
                                        <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;edit={$r.id|escape}#dns-manager" aria-label="{$dns_t.edit_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}">{$dns_t.edit|escape}</a>
                                        <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=record-delete&amp;zone={$zone.id|escape}&amp;record={$r.id|escape}#dns-manager" aria-label="{$dns_t.delete_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}">{$dns_t.delete|escape}</a>
                                    </div>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
            {/if}
            {if $pager.pages > 1}
                <nav class="dnsm-pager" aria-label="{$dns_t.record_pages|escape}">
                    {if $pager.prev}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;dnsq={$dns_search|escape:'url'}&amp;dnstype={$kind|escape:'url'}&amp;dnspage={$pager.prev|escape}#dnsm-records-title">{$dns_t.previous|escape}</a>{/if}
                    <span>{$dns_t.page_of|replace:':pages':$pager.pages|replace:':page':$pager.page|escape}</span>
                    {if $pager.next}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;dnsq={$dns_search|escape:'url'}&amp;dnstype={$kind|escape:'url'}&amp;dnspage={$pager.next|escape}#dnsm-records-title">{$dns_t.next|escape}</a>{/if}
                </nav>
            {/if}
        {/if}
    </section>

    {* DNSSEC-01: hidden when the domain is on no DNS server, or on one without DNSSEC. *}
    {if $dnssec}
    <section class="dnsm-section" aria-labelledby="dnsm-dnssec-title">
        <h3 id="dnsm-dnssec-title">{$dns_t.dnssec_title|escape}</h3>
        {if $dnssec.disable_pending}
            <p>{$dns_t.dnssec_waiting|escape}</p>
        {elseif $dnssec.enabled}
            <p>{$dns_t.dnssec_is_on|escape}{if $dnssec.last_synced} {$dns_t.checked_last|replace:':when':$dnssec.last_synced|escape}{/if}</p>
            {if $dnssec.ds_records|@count > 0}
                <p>{$dns_t.dnssec_give_ds|escape}</p>
                {foreach $dnssec.ds_records as $ds}<div class="dnsm-ds dnsm-mono">{$ds|escape}</div>{/foreach}
            {else}
                <p>{$dns_t.dnssec_no_ds|escape}</p>
            {/if}
            {* DNSSEC-OFF-01: the registrar's DS record first, or the domain stops working. *}
            <details>
                <summary>{$dns_t.dnssec_off|escape}</summary>
                <p>{$dns_t.dnssec_order|escape}</p>
                <ol>
                    <li>{$dns_t.dnssec_step_1|escape}</li>
                    <li>{$dns_t.dnssec_step_2|escape}</li>
                    <li>{$dns_t.dnssec_step_3|escape}</li>
                </ol>
                <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-dnssec-toggle#dns-manager">
                    <input type="hidden" name="csrf" value="{$csrf|escape}">
                    {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                    <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                    <input type="hidden" name="enable" value="0">
                    <label class="dnsm-check">
                        <input type="checkbox" name="ds_removed" value="1" required>
                        <span>{$dns_t.dnssec_ds_gone|escape}</span>
                    </label>
                    <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-danger">{$dns_t.dnssec_off|escape}</button></div>
                </form>
            </details>
        {else}
            <p>{$dns_t.dnssec_about|escape}</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-dnssec-toggle#dns-manager">
                <input type="hidden" name="csrf" value="{$csrf|escape}">
                {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <input type="hidden" name="enable" value="1">
                <button type="submit" class="btn btn-default">{$dns_t.dnssec_on|escape}</button>
            </form>
        {/if}
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>

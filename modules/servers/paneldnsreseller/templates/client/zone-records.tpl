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
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message{if !$form.record_id} id="dnsm-edit"{/if}>{$flash.msg|escape}</div>
    {/if}

    <div class="dnsm-hero dnsm-hero-z">
        <div class="dnsm-hero-top">
            <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>
            <div class="dnsm-hero-text">
                <div class="dnsm-title"><h2>{$zone.name|escape}</h2>{if $zone_head.label}<span class="dnsm-pill" data-s="{$zone_head.tone|escape}">{$zone_head.label|escape}</span>{/if}</div>
            </div>
        </div>
        <nav class="dnsm-tabs" aria-label="{$zone.name|escape}">
            <ul>
                <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-list" aria-hidden="true"></span>{$dns_t.records|escape}</a></li>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span>{$dns_t.nameservers|escape}</a></li>
                {if $zone_head.live}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span>{$dns_t.email_service|escape}</a></li>{/if}
                {* Only what this PanelDNS and the reseller's plan have. *}
                {if $zone_head.redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
            {* PHONE-FIRST-01: on a phone these are behind More, beside "Add a record". *}
            <div class="dnsm-actions dnsm-desk">
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$zone.id|escape}"><span class="dnsm-i dnsm-i-down" aria-hidden="true"></span>{$dns_t.download_records|escape}</a>
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.import|escape}</a>
                <a class="btn btn-sm dnsm-quiet" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-trash" aria-hidden="true"></span>{$dns_t.delete_domain|escape}</a>
            </div>

    </div>


    {if !$zone_live}
        <div class="alert alert-warning">{$dns_t.zone_not_live|escape}</div>
    {elseif $nameservers|@count > 0}
        {* NS-CARD-01: where to point this domain, without going back to the overview. *}
        {if $ns_check && $ns_check.state == 'here'}
            <div class="alert alert-success">{$dns_t.points_here|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.see_nameservers|escape}</a></div>
        {else}
            <details class="dnsm-line dnsm-phone">
                <summary><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span><span>{$ns_short|escape}</span><span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span></summary>
                <p>{$dns_t.works_once|escape}</p>
                <ul class="dnsm-ns dnsm-mono">
                    {foreach $nameservers as $ns}<li><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span><span>{$ns|escape}</span></li>{/foreach}
                </ul>
                <ol class="dnsm-steps">
                    <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_copy|escape}</a></li>
                    <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_nameservers|escape}</a></li>
                </ol>
            </details>
            <section class="dnsm-tight dnsm-desk dnsm-panel" style="margin-bottom:20px" aria-labelledby="dnsm-once">
                <div class="dnsm-cols">
                    <div>
                        <h3 id="dnsm-once" style="font-size:1.05em">{$dns_t.works_once|escape}</h3>
                        <ul class="dnsm-ns dnsm-mono" style="margin-top:4px">
                            {foreach $nameservers as $ns}<li><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span><span>{$ns|escape}</span></li>{/foreach}
                        </ul>
                    </div>
                    {* The order that avoids an outage: copy first, then change the nameservers. *}
                    <ol class="dnsm-steps" style="margin:0">
                        <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_copy|escape}</a></li>
                        <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.step_nameservers|escape}</a></li>
                    </ol>
                </div>
            </section>
        {/if}
    {/if}
    {if $cert_short}
        <details class="dnsm-line dnsm-phone" data-s="warn">
            <summary><span class="dnsm-i dnsm-i-alert" aria-hidden="true"></span><span>{$cert_short|escape}</span><span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span></summary>
            {foreach $certificates as $c}{if $c.bad}<p>{$c.text|escape}</p>{/if}{/foreach}
        </details>
    {/if}
    {foreach $certificates as $c}{if $c.bad}<p class="dnsm-fact dnsm-desk" data-s="warn"><span class="dnsm-i dnsm-i-alert" aria-hidden="true"></span><span>{$c.text|escape}</span></p>{/if}{/foreach}

    <section class="dnsm-add" aria-labelledby="dnsm-records-title">
        <div class="dnsm-head" style="margin:0;justify-content:flex-start">
            <h2 id="dnsm-records-title">{$dns_t.records|escape}</h2>
            {if !$error}<p class="dnsm-help dnsm-num" style="margin:0">{if $records_limit > 0}{$dns_t.used_of|replace:':used':$records_total|replace:':limit':$records_limit|escape}{else}{$dns_t.total|replace:':count':$records_total|escape}{/if}</p>{/if}
        </div>
        {* A button until it is needed; open while a record is edited, or a form came back. *}
        <details{if $form.record_id || $form.name || $form.content || $form.raw || $form.parts || $form.type != 'A' || (!$error && $records_total == 0)} open{/if}>
            <summary{if $form.record_id} id="dnsm-edit"{/if}><span class="dnsm-i {if $form.record_id}dnsm-i-edit{else}dnsm-i-plus{/if}" aria-hidden="true"></span><h3 id="dnsm-form-title">{if $form.record_id}{$dns_t.edit_record|escape}{else}{$dns_t.add_record_title|escape}{/if}</h3></summary>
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
                    <p class="dnsm-help" id="dnsm-name-help">{$dns_t.name_help|replace:':name':$zone.name|escape} {$dns_t.example|escape} <span class="dnsm-mono" id="dnsm-name-example">{if $form.type_fixed}www{else}{$names[$form.type]|escape}{/if}</span></p>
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
                                <summary><span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span>{$dns_t.one_line|escape}</summary>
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
                <summary><span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span>{$dns_t.advanced|escape}</summary>
                <div class="form-group dnsm-narrow">
                    <label for="dnsm-ttl">{$dns_t.ttl_label|escape}</label>
                    <input type="number" class="form-control" id="dnsm-ttl" name="ttl" value="{$form.ttl|escape}" min="60" max="86400" inputmode="numeric" aria-describedby="dnsm-ttl-help">
                    <p class="dnsm-help" id="dnsm-ttl-help">{$dns_t.ttl_help|escape}</p>
                </div>
            </details>

            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{if $form.record_id}{$dns_t.save_record|escape}{else}{$dns_t.add_record|escape}{/if}</button>
                {if $form.record_id}<a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.cancel|escape}</a>{/if}
            </div>
            <p class="dnsm-help" style="margin-top:12px">{$dns_t.takes_hours|escape}</p>
        </form>
        </details>
        <details class="dnsm-more dnsm-phone">
            <summary>{$dns_t.more|escape}<span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span></summary>
            <div class="dnsm-actions">
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$zone.id|escape}"><span class="dnsm-i dnsm-i-down" aria-hidden="true"></span>{$dns_t.download_records|escape}</a>
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.import|escape}</a>
                <a class="btn btn-sm dnsm-quiet" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-trash" aria-hidden="true"></span>{$dns_t.delete_domain|escape}</a>
            </div>
        </details>
        <div class="dnsm-wide">
        {if $error}
            <div class="alert alert-danger" role="alert">
                <p>{$error|escape}</p>
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{$dns_t.try_again|escape}</a>
            </div>
        {else}
            {* SEARCH-01: a plain GET form, so it works without JavaScript. *}
            {if $show_search}
                <form method="get" action="clientarea.php#dns-manager" role="search" class="dnsm-search dnsm-search-k">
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
                    <button type="submit" class="btn btn-default"><span class="dnsm-i dnsm-i-search" aria-hidden="true"></span><span class="dnsm-word">{$dns_t.search|escape}</span></button>
                </form>
                {if $dns_search || $kind}
                    <p role="status">{if $found == 1}{$dns_t.one_record_found|escape}{else}{$dns_t.records_found|replace:':count':$found|escape}{/if} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dnsm-records-title">{$dns_t.show_all|escape}</a></p>
                {/if}
            {/if}
            {if $records|@count == 0}
                <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i {if $records_total == 0}dnsm-i-list{else}dnsm-i-search{/if}"></span></span><p>{if $records_total == 0}{$dns_t.no_records|escape}{else}{$dns_t.no_records_here|escape}{/if}</p></div>
            {else}
                <table class="table dnsm-rec" role="table" aria-labelledby="dnsm-records-title">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col" class="dnsm-w-type">{$dns_t.type|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-w-name">{$dns_t.name|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $records as $r}
                        <tr role="row">
                            <td role="cell" data-label="{$dns_t.type|escape}" data-plain class="dnsm-c1"><span class="dnsm-type" data-t="{$r.type|escape}">{$r.type|escape}</span></td>
                            <td role="cell" data-label="{$dns_t.name|escape}" data-plain class="dnsm-mono dnsm-c2">{if $r.name == '' || $r.name == '@'}<span class="dnsm-host">{$zone.name|escape}</span>{else}<span class="dnsm-host">{$r.name|escape}</span><span class="dnsm-dim">.{$zone.name|escape}</span>{/if}</td>
                            <td role="cell" data-label="{$dns_t.value|escape}" data-plain{if $r.lock} colspan="2"{/if}>
                                <div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><div><span class="dnsm-mono">{$r.content|escape}</span>{if $r.shows_priority}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$r.priority|escape}</div>{/if}{if $r.note}<div class="dnsm-help">{$dns_t.note_is|replace:':note':$r.note|escape}</div>{/if}{if $r.lock}<div class="dnsm-help dnsm-lock"><span class="dnsm-i dnsm-i-lock" aria-hidden="true"></span><span>{$r.lock|escape}</span></div>{/if}</div></div>
                            </td>
                            {if !$r.lock}<td role="cell" class="dnsm-actions-cell"><div class="dnsm-actions">
                                    <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;edit={$r.id|escape}#dnsm-edit" aria-label="{$dns_t.edit_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}"><span class="dnsm-i dnsm-i-edit" aria-hidden="true"></span>{$dns_t.edit|escape}</a>
                                    <a class="btn btn-sm dnsm-quiet" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=record-delete&amp;zone={$zone.id|escape}&amp;record={$r.id|escape}#dns-manager" aria-label="{$dns_t.delete_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}"><span class="dnsm-i dnsm-i-trash" aria-hidden="true"></span>{$dns_t.delete|escape}</a>
                                </div></td>{/if}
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
        </div>
    </section>

    {* DNSSEC-01: hidden when the domain is on no DNS server, or on one without DNSSEC. *}
    {if $dnssec}
    <section class="dnsm-section dnsm-panel" aria-labelledby="dnsm-dnssec-title">
        <div class="dnsm-ph"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-shield"></span></span><h3 id="dnsm-dnssec-title">{$dns_t.dnssec_title|escape}</h3></div>
        {if $dnssec.disable_pending}
            <div class="alert alert-info">{$dns_t.dnssec_waiting|escape}</div>
        {elseif $dnssec.enabled}
            <p><span class="dnsm-pill" data-s="ok">{$dns_t.dnssec_is_on|escape}</span>{if $dnssec.last_synced} <span class="dnsm-help">{$dns_t.checked_last|replace:':when':$dnssec.last_synced|escape}</span>{/if}</p>
            {if $dnssec.ds_records|@count > 0}
                <p>{$dns_t.dnssec_give_ds|escape}</p>
                {foreach $dnssec.ds_records as $ds}<div class="dnsm-code dnsm-mono">{$ds|escape}</div>{/foreach}
            {else}
                <p>{$dns_t.dnssec_no_ds|escape}</p>
            {/if}
            {* DNSSEC-OFF-01: the registrar's DS record first, or the domain stops working. *}
            <details>
                <summary><span class="dnsm-i dnsm-i-turn" aria-hidden="true"></span>{$dns_t.dnssec_off|escape}</summary>
                <p>{$dns_t.dnssec_order|escape}</p>
                <ol class="dnsm-steps" style="margin:0 0 14px">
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
            <div class="dnsm-two"><p>{$dns_t.dnssec_about|escape}</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-dnssec-toggle#dns-manager">
                <input type="hidden" name="csrf" value="{$csrf|escape}">
                {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <input type="hidden" name="enable" value="1">
                <button type="submit" class="btn btn-default">{$dns_t.dnssec_on|escape}</button>
            </form></div>
        {/if}
    </section>
    {/if}
    {foreach $certificates as $c}{if !$c.bad}<p class="dnsm-fact"><span class="dnsm-i dnsm-i-lock" aria-hidden="true"></span><span>{$c.text|escape}</span></p>{/if}{/foreach}
    {if $lookups}<p class="dnsm-fact"><span class="dnsm-i dnsm-i-chart" aria-hidden="true"></span><span>{$lookups|escape}</span></p>{/if}

<script>{$ui_js nofilter}</script>
</div>

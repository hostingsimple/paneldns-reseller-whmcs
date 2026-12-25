(function () {
  var root = document.getElementById('dns-manager');
  if (!root) return;

  // Read the result of the last action out first.
  var message = root.querySelector('[data-dnsm-message]');
  if (message) message.focus({ preventScroll: true });

  // A second click must not send the form again.
  root.addEventListener('submit', function (e) {
    if (e.target.getAttribute('data-sent')) { e.preventDefault(); return; }
    e.target.setAttribute('data-sent', '1');
  });
  window.addEventListener('pageshow', function () {
    root.querySelectorAll('form[data-sent]').forEach(function (f) { f.removeAttribute('data-sent'); });
  });

  // Email setup: a field that only one mail service needs is shown only for that one.
  root.querySelectorAll('[data-dnsm-mail]').forEach(function (field) {
    var services = field.closest('form').querySelectorAll('input[name=dnsmail]');
    function show() {
      field.hidden = !Array.prototype.some.call(services, function (s) {
        return s.checked && s.value === field.getAttribute('data-dnsm-mail');
      });
    }
    services.forEach(function (s) { s.addEventListener('change', show); });
    show();
  });

  // Explain the chosen record type, and ask for a priority only when it has one.
  var type = root.querySelector('#dnsm-type');
  if (!type || type.tagName !== 'SELECT') return;
  var help = root.querySelector('#dnsm-type-help');
  var example = root.querySelector('#dnsm-example');
  var priority = root.querySelector('#dnsm-priority-field');
  var value = root.querySelector('#dnsm-value-field');
  var sets = root.querySelectorAll('[data-dnsm-parts]');
  function update() {
    var chosen = type.options[type.selectedIndex];
    help.textContent = chosen.getAttribute('data-help');
    example.textContent = chosen.getAttribute('data-example');
    root.querySelector('#dnsm-value-label').textContent = chosen.getAttribute('data-label');
    root.querySelector('#dnsm-name-example').textContent = chosen.getAttribute('data-name');
    // SRV, CAA, TLSA and SSHFP have fields of their own instead of one value.
    var parts = false;
    sets.forEach(function (set) {
      var on = set.getAttribute('data-dnsm-parts') === chosen.value;
      set.hidden = set.disabled = !on;
      parts = parts || on;
    });
    value.hidden = value.querySelector('input').disabled = parts;
    var needed = chosen.value === 'MX' || chosen.value === 'SRV';
    priority.hidden = !needed;
    priority.querySelector('input').required = needed;
  }
  type.addEventListener('change', update);
  update();
}());

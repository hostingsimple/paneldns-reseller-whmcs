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

  // Explain the chosen record type, and ask for a priority only when it has one.
  var type = root.querySelector('#dnsm-type');
  if (!type || type.tagName !== 'SELECT') return;
  var help = root.querySelector('#dnsm-type-help');
  var example = root.querySelector('#dnsm-example');
  var priority = root.querySelector('#dnsm-priority-field');
  function update() {
    var chosen = type.options[type.selectedIndex];
    help.textContent = chosen.getAttribute('data-help');
    example.textContent = chosen.getAttribute('data-example');
    var needed = chosen.value === 'MX' || chosen.value === 'SRV';
    priority.hidden = !needed;
    priority.querySelector('input').required = needed;
  }
  type.addEventListener('change', update);
  update();
}());

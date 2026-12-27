/* Shared browser helpers. Icon set is local: assets/icons.svg. */
(function () {
  function iconBase() {
    return (document.body && document.body.getAttribute('data-icon-base')) || 'assets/icons.svg';
  }
  window.icon = function (name, cls) {
    var safe = String(name).replace(/[^a-z0-9-]/g, '');
    var className = 'icon' + (cls ? ' ' + cls : '');
    return '<svg class="' + className + '" aria-hidden="true" focusable="false"><use href="' +
      iconBase() + '#i-' + safe + '"></use></svg>';
  };
  window.escapeHtml = function (value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  };
})();

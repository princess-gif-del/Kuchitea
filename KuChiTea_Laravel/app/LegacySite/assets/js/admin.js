// Handle add and edit buttons
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-new],[data-edit]');

    if (!b) return;

    // Get modal and form data
    var m = document.getElementById(b.dataset.modal);
    var f = m.querySelector('form');
    var d = b.dataset.edit ? JSON.parse(b.dataset.edit) : {};

    // Reset form fields
    f.reset();

    // Fill form fields when editing
    f.querySelectorAll('[name]').forEach(function (el) {
        if (!(el.name in d)) return;

        if (el.type === 'checkbox') {
            el.checked = +d[el.name] === 1;
        } else {
            el.value = d[el.name] == null ? '' : d[el.name];
        }
    });

    // Update modal title
    var t = m.querySelector('.modal-title');

    if (t && b.dataset.title) {
        t.textContent = b.dataset.title;
    }

    // Trigger modal fill event
    f.dispatchEvent(new Event('modalfill'));

    // Show modal
    bootstrap.Modal.getOrCreateInstance(m).show();
});
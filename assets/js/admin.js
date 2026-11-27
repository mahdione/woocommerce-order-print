document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('.wcop-filters');

    if (!form) {
        return;
    }

    form.addEventListener('submit', function (event) {
        var boxes = form.querySelectorAll('input[name="wcop_status[]"]');
        var checked = Array.prototype.some.call(boxes, function (box) {
            return box.checked;
        });

        if (checked) {
            return;
        }

        var message = form.querySelector('.wcop-status-error');

        if (!message) {
            message = document.createElement('p');
            message.className = 'wcop-status-error';
            message.style.color = '#b32d2e';
            message.textContent = 'حداقل یک وضعیت سفارش را انتخاب کنید.';
            form.appendChild(message);
        }

        event.preventDefault();
    });
});

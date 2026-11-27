(function () {
    'use strict';

    function toPersianDigits(value) {
        return String(value).replace(/\d/g, function (digit) {
            return '۰۱۲۳۴۵۶۷۸۹'.charAt(Number(digit));
        });
    }

    function setupInvoiceSelection() {
        var form = document.getElementById('wcop-invoices-form');

        if (!form) {
            return;
        }

        var selectAll = document.getElementById('wcop-select-all');
        var counter = document.getElementById('wcop-selected-count');

        function boxes() {
            return Array.prototype.slice.call(form.querySelectorAll('input[name="wcop_order_ids[]"]'));
        }

        function refresh() {
            var list = boxes();
            var selected = list.filter(function (box) { return box.checked; }).length;

            if (counter) {
                counter.textContent = toPersianDigits(selected);
            }

            if (selectAll) {
                selectAll.checked = selected > 0 && selected === list.length;
                selectAll.indeterminate = selected > 0 && selected < list.length;
            }
        }

        if (selectAll) {
            selectAll.addEventListener('change', function () {
                boxes().forEach(function (box) { box.checked = selectAll.checked; });
                refresh();
            });
        }

        form.addEventListener('change', function (event) {
            if (event.target && event.target.name === 'wcop_order_ids[]') {
                refresh();
            }
        });

        form.addEventListener('click', function (event) {
            if (event.target.closest('a, button, input, label, select, textarea')) {
                return;
            }

            var row = event.target.closest('.wcop-invoice-row');

            if (!row) {
                return;
            }

            var box = row.querySelector('input[name="wcop_order_ids[]"]');

            if (!box) {
                return;
            }

            box.checked = !box.checked;
            refresh();
        });

        form.addEventListener('submit', function (event) {
            var hasSelection = boxes().some(function (box) { return box.checked; });

            if (!hasSelection) {
                event.preventDefault();
                window.alert('برای چاپ، حداقل یک سفارش را انتخاب کنید.');
            }
        });

        refresh();
    }

    function setupFilters() {
        var form = document.querySelector('.wcop-invoices-filters');

        if (!form) {
            return;
        }

        form.addEventListener('submit', function (event) {
            var statuses = form.querySelectorAll('input[name="wcop_status[]"]');
            var hasStatus = Array.prototype.some.call(statuses, function (box) { return box.checked; });
            var error = form.querySelector('.wcop-status-error');
            var from = form.querySelector('[name="wcop_from"]');
            var to = form.querySelector('[name="wcop_to"]');

            if (!hasStatus) {
                event.preventDefault();

                if (error) {
                    error.hidden = false;
                }

                return;
            }

            if (error) {
                error.hidden = true;
            }

            if (from && to && from.value && to.value && from.value > to.value) {
                event.preventDefault();
                window.alert('تاریخ شروع نباید بعد از تاریخ پایان باشد.');
                to.focus();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupInvoiceSelection();
        setupFilters();
    });
})();

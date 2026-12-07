// Layout and class adjustments from Vuexy app-user-list.js / app-access-permission.js.
export function templateTableLayout(searchPlaceholder, buttons = []) {
    return {
        topStart: {
            rowClass: 'row m-3 my-0 justify-content-between',
            features: [{ pageLength: { menu: [10, 25, 50, 100], text: '_MENU_' } }],
        },
        topEnd: {
            features: [
                { search: { placeholder: searchPlaceholder, text: '_INPUT_' } },
                ...(buttons.length ? [{ buttons }] : []),
            ],
        },
        bottomStart: { rowClass: 'row mx-3 justify-content-between', features: ['info'] },
        bottomEnd: 'paging',
    };
}
export const templateTableLanguage = {
    emptyTable: 'Belum ada data',
    zeroRecords: 'Data tidak ditemukan',
    info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
    infoEmpty: '0 data',
    infoFiltered: '(dari _MAX_ data)',
    lengthMenu: '_MENU_',
    search: '',
    processing: 'Memuat…',
    loadingRecords: 'Memuat…',
    paginate: {
        next: '<i class="icon-base ti tabler-chevron-right scaleX-n1-rtl icon-18px"></i>',
        previous: '<i class="icon-base ti tabler-chevron-left scaleX-n1-rtl icon-18px"></i>',
        first: '<i class="icon-base ti tabler-chevrons-left scaleX-n1-rtl icon-18px"></i>',
        last: '<i class="icon-base ti tabler-chevrons-right scaleX-n1-rtl icon-18px"></i>',
    },
    aria: {
        paginate: {
            next: 'Halaman berikutnya',
            previous: 'Halaman sebelumnya',
            first: 'Halaman pertama',
            last: 'Halaman terakhir',
        },
    },
};
// Vuexy app-user-list.js responsive detail modal; action controls stay in the live table.
export function templateTableResponsive(label) {
    return {
        details: {
            display: DataTable.Responsive.display.modal({
                header: (row) => 'Detail ' + escapeTableText(label(row.data())),
            }),
            type: 'column',
            renderer(api, rowIdx, columns) {
                const data = columns
                    .filter((column) => column.title !== '' && column.title !== 'Aksi')
                    .map(
                        (column) =>
                            `<tr data-dt-row="${column.rowIndex}" data-dt-column="${column.columnIndex}"><td>${escapeTableText(column.title)}:</td><td>${column.data}</td></tr>`,
                    )
                    .join('');
                if (!data) return false;
                const div = document.createElement('div');
                div.classList.add('table-responsive');
                const table = document.createElement('table');
                div.appendChild(table);
                table.classList.add('table');
                const tbody = document.createElement('tbody');
                tbody.innerHTML = data;
                table.appendChild(tbody);
                return div;
            },
        },
    };
}
export const templateTableControl = {
    data: null,
    defaultContent: '',
    className: 'control',
    orderable: false,
    searchable: false,
    responsivePriority: 2,
};
export function normalizeTemplateTable(container) {
    const elementsToModify = [
        { selector: '.dt-buttons .btn', classToRemove: 'btn-secondary' },
        { selector: '.dt-search .form-control', classToRemove: 'form-control-sm' },
        { selector: '.dt-length .form-select', classToRemove: 'form-select-sm' },
        { selector: '.dt-length', classToAdd: 'mb-0 mb-md-4' },
        { selector: '.dt-buttons', classToAdd: 'mb-0' },
        {
            selector: '.dt-layout-end',
            classToRemove: 'justify-content-between',
            classToAdd:
                'justify-content-md-between justify-content-center d-flex flex-wrap gap-md-4 mb-sm-0 mb-6 mt-0',
        },
        { selector: '.dt-layout-start', classToAdd: 'mt-0' },
        { selector: '.dt-layout-table', classToRemove: 'row mt-2' },
        {
            selector: '.dt-layout-full',
            classToRemove: 'col-md col-12',
            classToAdd: 'table-responsive',
        },
    ];
    elementsToModify.forEach(({ selector, classToRemove, classToAdd }) => {
        container.querySelectorAll(selector).forEach((element) => {
            classToRemove?.split(' ').forEach((name) => element.classList.remove(name));
            classToAdd?.split(' ').forEach((name) => element.classList.add(name));
        });
    });
    container.querySelectorAll('.dt-search input').forEach((input) => {
        input.setAttribute('aria-label', input.placeholder || 'Cari data');
        input.maxLength = 100;
    });
    container
        .querySelectorAll('.dt-length select')
        .forEach((select) => select.setAttribute('aria-label', 'Jumlah data per halaman'));
}
export function escapeTableText(value) {
    const text = document.createElement('span');
    text.textContent = value ?? '';
    return text.innerHTML;
}

export function templateTableAction(id, label, icon, action) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-text-secondary rounded-pill waves-effect btn-icon';
    button.dataset.id = id;
    button.dataset.action = action;
    button.setAttribute('aria-label', label);
    const symbol = document.createElement('i');
    symbol.className = `icon-base ti tabler-${icon} icon-22px`;
    symbol.setAttribute('aria-hidden', 'true');
    button.append(symbol);
    return button;
}

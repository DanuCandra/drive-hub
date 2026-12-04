import { escapeTableText } from './admin-datatables';

let notyf;

export function notify(type, message) {
    notyf ??= new window.Notyf({
        position: { x: 'right', y: 'top' },
        dismissible: true,
        ripple: !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        types: [
            {
                type: 'success',
                background: '#17653c',
                className: 'notyf__success',
                icon: {
                    tagName: 'i',
                    className: 'icon-base ti tabler-circle-check-filled icon-md text-white',
                },
            },
            {
                type: 'error',
                background: '#aa272c',
                className: 'notyf__error',
                icon: {
                    tagName: 'i',
                    className: 'icon-base ti tabler-circle-x-filled icon-md text-white',
                },
            },
        ],
    });
    notyf.open({
        type,
        message: escapeTableText(message),
        duration: type === 'error' ? 6500 : 3500,
    });
    const dismiss = document.querySelector('.notyf__toast:last-child .notyf__dismiss-btn');
    dismiss?.setAttribute('aria-label', 'Tutup notifikasi');
}

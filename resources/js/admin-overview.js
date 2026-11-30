import { http, apiMessage } from './services/http';

export async function initializeOverview() {
    const panel = document.getElementById('admin-summary');
    let busy = false;
    async function load() {
        if (busy) return;
        busy = true;
        panel.setAttribute('aria-busy', 'true');
        show('loading');
        try {
            const { data: response } = await http.get(panel.dataset.url);
            const counts = response.data;
            const keys = ['drivers', 'users', 'vehicles', 'locations'];
            if (
                !counts ||
                !keys.every((key) => Number.isInteger(counts[key]) && counts[key] >= 0)
            ) {
                throw new Error('Data belum dapat dimuat. Coba lagi.');
            }
            for (const key of keys) {
                panel.querySelector('[data-summary-value="' + key + '"]').textContent =
                    new Intl.NumberFormat('id-ID').format(counts[key]);
            }
            show(keys.every((key) => counts[key] === 0) ? 'empty' : 'ready');
        } catch (error) {
            panel.querySelector('[data-summary-error]').textContent = apiMessage(error);
            show('error');
        } finally {
            busy = false;
            panel.setAttribute('aria-busy', 'false');
        }
    }
    function show(state) {
        panel.querySelectorAll('[data-summary-state]').forEach((element) => {
            element.hidden = element.dataset.summaryState !== state;
        });
    }
    panel.querySelector('[data-summary-retry]').addEventListener('click', () => void load());
    await load();
}

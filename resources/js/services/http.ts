import axios from 'axios';
export const http = axios.create({
    baseURL: '/api/v1',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    withCredentials: true,
    withXSRFToken: true,
    timeout: 15000,
});
http.interceptors.response.use(undefined, (error: unknown) => {
    if (axios.isAxiosError(error) && [401, 419].includes(error.response?.status ?? 0)) {
        window.dispatchEvent(new Event('drivehub:session-ended'));
    }
    return Promise.reject(error);
});
export function apiMessage(error: unknown): string {
    if (!axios.isAxiosError(error))
        return error instanceof Error ? error.message : 'Permintaan belum berhasil. Coba lagi.';
    if (!error.response) return 'Koneksi terputus. Periksa jaringan lalu coba lagi.';
    if (error.response.status === 429) {
        const seconds = Number(error.response.headers['retry-after']);
        return (
            'Terlalu banyak percobaan. Coba lagi' +
            (seconds > 0 ? ' dalam ' + seconds + ' detik.' : ' sebentar lagi.')
        );
    }
    if ([401, 419].includes(error.response.status)) return 'Sesi berakhir. Silakan masuk kembali.';
    if (error.response.status >= 500) return 'Server belum dapat dihubungi. Coba lagi.';
    return typeof error.response.data?.message === 'string'
        ? error.response.data.message
        : 'Permintaan belum berhasil. Coba lagi.';
}
export function apiErrors(error: unknown): Record<string, string[]> {
    return axios.isAxiosError(error) && error.response?.status === 422
        ? (error.response.data?.errors ?? {})
        : {};
}

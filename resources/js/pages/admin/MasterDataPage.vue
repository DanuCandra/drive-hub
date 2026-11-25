<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter, onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router';
import { Plus, Search, Pencil, ArrowLeft, ChevronLeft, ChevronRight, RefreshCw } from '@lucide/vue';
import AdminNavigation from '@/components/app/AdminNavigation.vue';
import DesignSystemButton from '@/components/app/DesignSystemButton.vue';
import PasswordField from '@/components/app/PasswordField.vue';
import MasterDataState from '@/components/app/MasterDataState.vue';
import PortalSelect from '@/components/app/PortalSelect.vue';
import { Input } from '@/components/ui/input';
import { UserRound } from '@lucide/vue';
import { useAuthStore } from '@/stores/auth';
import { authHome } from '@/lib/auth-navigation';
import { http, apiErrors, apiMessage } from '@/services/http';
import {
    masterEntities,
    masterLabels,
    masterFields,
    masterPayload,
    type MasterEntity,
    type MasterField,
    type MasterRecord,
    type MasterPage,
    type MasterValue,
} from '@/lib/master-data';
import '../../../css/admin-dashboard.css';
import '../../../css/master-data.css';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const entity = computed(() =>
    masterEntities.includes(route.params.entity as MasterEntity)
        ? (route.params.entity as MasterEntity)
        : 'accounts',
);
const title = computed(() => masterLabels[entity.value]);
const role = computed(() => (auth.account?.role === 'it' ? 'it' : 'ga'));
const initials = computed(() =>
    (auth.account?.name ?? '')
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase(),
);
const rows = ref<MasterRecord[]>([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const search = ref('');
const active = ref('');
const loading = ref(true);
const loadError = ref('');
const editing = ref(false);
const selected = ref<MasterRecord | null>(null);
const form = ref<Record<string, MasterValue>>({});
const initialPassword = ref('');
const baseline = ref('');
const saving = ref(false);
const formLoading = ref(false);
const formError = ref('');
const errors = ref<Record<string, string[]>>({});
const notice = ref('');
const references = ref<Partial<Record<MasterEntity, MasterRecord[]>>>({});
let sequence = 0;
const dirty = computed(
    () => editing.value && JSON.stringify([form.value, initialPassword.value]) !== baseline.value,
);
const canCreate = computed(() => !['drivers', 'passengers'].includes(entity.value));
const visibleFields = computed(() =>
    masterFields[entity.value].filter(
        (field) =>
            entity.value !== 'standards' ||
            (field.key !== 'origin_type' &&
                (form.value.origin_type === 'AST' ||
                    !['outbound_minutes', 'return_minutes'].includes(field.key))),
    ),
);
watch(
    () => [entity.value, form.value.passenger_id, references.value.passengers],
    () => {
        if (entity.value !== 'standards') return;
        const passenger = references.value.passengers?.find(
            (item) => item.id === String(form.value.passenger_id),
        );
        form.value.origin_type = passenger?.default_origin_type ?? '';
    },
    { flush: 'sync' },
);
const extraErrors = computed(() =>
    Object.entries(errors.value).map(([key, messages]) => {
        const field = masterFields[entity.value].find((field) => field.key === key);
        return {
            key,
            messages,
            label: field?.label ?? (key === 'password' ? 'Password awal' : 'Data'),
            target: field || key === 'password' ? 'master-' + key : null,
        };
    }),
);
function canLeave(): boolean {
    if (!auth.account) return true;
    return (
        !saving.value &&
        (!dirty.value || window.confirm('Perubahan belum disimpan. Tinggalkan formulir?'))
    );
}
function focusError(id: string): void {
    document.getElementById(id)?.focus();
}
onBeforeRouteLeave(canLeave);
onBeforeRouteUpdate(canLeave);
async function load(page = 1): Promise<void> {
    const current = ++sequence;
    loading.value = true;
    loadError.value = '';
    try {
        const response = await http.get<MasterPage>('/master/' + entity.value, {
            params: { page, q: search.value, active: active.value },
        });
        if (current !== sequence) return;
        rows.value = response.data.data;
        meta.value = response.data.meta;
    } catch (error) {
        if (current === sequence) loadError.value = apiMessage(error);
    } finally {
        if (current === sequence) loading.value = false;
    }
}
async function loadReferences(): Promise<void> {
    const sources = [
        ...new Set(
            masterFields[entity.value]
                .map((field) => field.source)
                .filter((source) => source && masterEntities.includes(source as MasterEntity)),
        ),
    ] as MasterEntity[];
    const entries = await Promise.all(
        sources.map(async (source) => {
            const values: MasterRecord[] = [];
            let page = 1;
            let last = 1;
            do {
                const response = await http.get<MasterPage>('/master/' + source, {
                    params: { page, per_page: 100 },
                });
                values.push(...response.data.data);
                last = response.data.meta.last_page;
                page++;
            } while (page <= last);
            return [source, values] as const;
        }),
    );
    references.value = Object.fromEntries(entries);
}
async function open(record: MasterRecord | null = null): Promise<void> {
    if (!canLeave()) return;
    editing.value = true;
    selected.value = record;
    formError.value = '';
    errors.value = {};
    notice.value = '';
    form.value = Object.fromEntries(
        masterFields[entity.value].map((field) => [
            field.key,
            record?.[field.key] ??
                (field.type === 'checkbox'
                    ? true
                    : field.source === 'origin'
                      ? 'AST'
                      : field.key === 'role'
                        ? 'driver'
                        : ''),
        ]),
    );
    initialPassword.value = '';
    baseline.value = JSON.stringify([form.value, initialPassword.value]);
    formLoading.value = true;
    try {
        await loadReferences();
        baseline.value = JSON.stringify([form.value, initialPassword.value]);
    } catch (error) {
        formError.value = apiMessage(error);
    } finally {
        formLoading.value = false;
        await nextTick();
        document.getElementById('master-form-title')?.focus();
    }
}
function close(): void {
    if (canLeave()) {
        editing.value = false;
        formError.value = '';
        initialPassword.value = '';
    }
}
function options(field: MasterField): { id: string; label: string; disabled?: boolean }[] {
    if (field.source === 'origin') return ['AST', 'MESS'].map((id) => ({ id, label: id }));
    if (field.source === 'role')
        return (role.value === 'it' ? ['driver', 'user', 'ga', 'it'] : ['driver', 'user']).map(
            (id) => ({
                id,
                label: { driver: 'Driver', user: 'User', ga: 'GA', it: 'IT' }[id] ?? id,
            }),
        );
    let records = references.value[field.source as MasterEntity] ?? [];
    if (field.source === 'passengers' && entity.value === 'drivers')
        records = records.filter(
            (item) => item.default_origin_type === form.value.default_origin_type,
        );
    return records.map((item) => ({
        id: item.id,
        label:
            (item.plate_number ? item.plate_number + ' · ' : '') +
            item.name +
            (entity.value === 'standards' && field.source === 'passengers'
                ? ' · ' + item.default_origin_type
                : '') +
            (item.is_active ? '' : ' · Nonaktif'),
        disabled: !item.is_active,
    }));
}
async function save(): Promise<void> {
    if (saving.value || formLoading.value) return;
    saving.value = true;
    errors.value = {};
    formError.value = '';
    const payload = {
        ...masterPayload(entity.value, form.value),
        ...(selected.value
            ? { revision: selected.value.revision }
            : entity.value === 'accounts'
              ? { password: initialPassword.value }
              : {}),
    };
    try {
        await http.get('/auth/csrf-cookie');
        if (selected.value)
            await http.put('/master/' + entity.value + '/' + selected.value.id, payload);
        else await http.post('/master/' + entity.value, payload);
        if (entity.value === 'accounts' && selected.value?.id === auth.account?.id)
            await auth.load(true);
        editing.value = false;
        if (auth.account && !['it', 'ga'].includes(auth.account.role)) {
            saving.value = false;
            await router.replace(authHome(auth.account.role));
            return;
        }
        initialPassword.value = '';
        notice.value = 'Data tersimpan.';
        await load();
    } catch (error) {
        errors.value = apiErrors(error);
        formError.value = Object.keys(errors.value).length
            ? 'Periksa kembali isian berikut.'
            : apiMessage(error);
        await nextTick();
        document.getElementById('master-form-error')?.focus();
    } finally {
        saving.value = false;
    }
}
function description(record: MasterRecord): string {
    if (entity.value === 'accounts')
        return String(record.nik) + ' · ' + String(record.role).toUpperCase();
    if (entity.value === 'vehicles') return String(record.plate_number);
    if (entity.value === 'standards') return String(record.origin_type);
    return String(record.nik) + ' · ' + String(record.default_origin_type);
}
watch(
    entity,
    () => {
        editing.value = false;
        selected.value = null;
        search.value = '';
        active.value = '';
        notice.value = '';
        void load();
    },
    { immediate: true },
);
</script>

<template>
    <div class="ds-preview admin-app master-app">
        <a class="skip-link" href="#main-content">Lewati ke konten</a>
        <aside class="admin-sidebar">
            <AdminNavigation
                :role="role"
                :active="entity"
                :pending="0"
                :profile-name="auth.account?.name ?? ''"
                :profile-initials="initials"
                operational
            />
        </aside>
        <div class="admin-workspace">
            <header class="admin-topbar">
                <RouterLink
                    to="/review/account"
                    class="ds-icon-button master-mobile-account"
                    aria-label="Buka akun"
                    ><UserRound aria-hidden="true"
                /></RouterLink>
                <span>Master data</span
                ><span class="master-topbar-role">{{
                    role === 'it' ? 'Administrasi IT' : 'General Affairs'
                }}</span>
            </header>
            <main id="main-content" class="admin-content master-content" tabindex="-1">
                <template v-if="!editing">
                    <div class="master-heading">
                        <div>
                            <h1>{{ title }}</h1>
                            <p>{{ meta.total }} data</p>
                        </div>
                        <DesignSystemButton v-if="canCreate" @click="open()"
                            ><Plus aria-hidden="true" />{{
                                entity === 'standards'
                                    ? 'Tambah standar'
                                    : 'Tambah ' + title.toLowerCase()
                            }}</DesignSystemButton
                        ><RouterLink v-else to="/review/master/accounts" class="master-text-link"
                            >Kelola akun<ChevronRight aria-hidden="true"
                        /></RouterLink>
                    </div>
                    <p v-if="notice" class="auth-success" role="status">{{ notice }}</p>
                    <form class="master-toolbar" role="search" @submit.prevent="load()">
                        <div class="master-search">
                            <label class="ds-sr-only" for="master-search"
                                >Cari {{ title.toLowerCase() }}</label
                            ><Search aria-hidden="true" /><Input
                                id="master-search"
                                v-model="search"
                                class="ds-input"
                                :placeholder="'Cari ' + title.toLowerCase()"
                                maxlength="100"
                            /><button type="submit" class="ds-icon-button" aria-label="Cari">
                                <ChevronRight aria-hidden="true" />
                            </button>
                        </div>
                        <div v-if="entity !== 'standards'" class="master-filter">
                            <label class="ds-sr-only" for="master-status">Status</label
                            ><PortalSelect id="master-status" v-model="active" @change="load()"
                                ><option value="">Semua status</option>
                                <option value="1">Aktif</option>
                                <option value="0">Nonaktif</option></PortalSelect
                            >
                        </div>
                        <button
                            class="ds-icon-button"
                            type="button"
                            aria-label="Muat ulang data"
                            :disabled="loading"
                            @click="load(meta.current_page)"
                        >
                            <RefreshCw aria-hidden="true" />
                        </button>
                    </form>
                    <section class="master-records" :aria-busy="loading">
                        <MasterDataState
                            v-if="loading || loadError || !rows.length"
                            :status="loading ? 'loading' : loadError ? 'error' : 'empty'"
                            :message="
                                loadError ||
                                (search || active
                                    ? 'Tidak ada hasil yang sesuai.'
                                    : ['drivers', 'passengers'].includes(entity)
                                      ? 'Tambahkan akun untuk membuat profil.'
                                      : '')
                            "
                            @retry="load()"
                        />
                        <div v-else class="master-table-scroll">
                            <table class="master-table">
                                <caption class="ds-sr-only">
                                    Daftar
                                    {{
                                        title.toLowerCase()
                                    }}
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">
                                            {{ entity === 'standards' ? 'User' : 'Nama' }}
                                        </th>
                                        <th v-if="entity !== 'accounts'" scope="col">
                                            {{
                                                entity === 'standards'
                                                    ? 'Waktu jemput'
                                                    : entity === 'drivers'
                                                      ? 'Default layanan'
                                                      : entity === 'passengers'
                                                        ? 'Driver default'
                                                        : 'Keterangan'
                                            }}
                                        </th>
                                        <th scope="col">
                                            {{ entity === 'standards' ? 'AST → User' : 'Status' }}
                                        </th>
                                        <th v-if="entity === 'standards'" scope="col">
                                            User → AST
                                        </th>
                                        <th scope="col">
                                            <span class="ds-sr-only">Tindakan</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="record in rows" :key="record.id">
                                        <td>
                                            <strong>{{ record.name }}</strong><small>{{
                                                description(record)
                                            }}</small>
                                        </td>
                                        <td v-if="entity === 'standards'">
                                            <strong>{{ record.pickup_time }}</strong>
                                        </td>
                                        <td v-else-if="entity === 'drivers'">
                                            <strong>{{
                                                record.default_passenger_name || 'User belum diatur'
                                            }}</strong>
                                            <small
                                                >{{
                                                    record.default_vehicle_name ||
                                                    'Kendaraan belum diatur'
                                                }}
                                                · Pulang
                                                {{ record.default_return_destination_type }}</small
                                            >
                                        </td>
                                        <td v-else-if="entity === 'passengers'">
                                            {{ record.default_driver_name || '—' }}
                                        </td>
                                        <td v-else-if="entity === 'vehicles'">
                                            {{ record.vehicle_type || '—' }}
                                        </td>
                                        <td v-if="entity === 'standards'">
                                            {{
                                                record.origin_type === 'MESS'
                                                    ? '—'
                                                    : record.outbound_minutes === null
                                                      ? 'Belum diatur'
                                                      : record.outbound_minutes + ' menit'
                                            }}
                                        </td>
                                        <td v-else>
                                            <span
                                                class="master-status"
                                                :class="{
                                                    'master-status--inactive': !record.is_active,
                                                }"
                                                >{{ record.is_active ? 'Aktif' : 'Nonaktif' }}</span
                                            >
                                        </td>
                                        <td v-if="entity === 'standards'">
                                            {{
                                                record.origin_type === 'MESS'
                                                    ? '—'
                                                    : record.return_minutes === null
                                                      ? 'Belum diatur'
                                                      : record.return_minutes + ' menit'
                                            }}
                                        </td>
                                        <td>
                                            <button
                                                class="ds-icon-button"
                                                :aria-label="'Edit ' + record.name"
                                                @click="open(record)"
                                            >
                                                <Pencil aria-hidden="true" />
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <nav
                        v-if="!loading && !loadError && meta.last_page > 1"
                        class="master-pagination"
                        aria-label="Halaman data"
                    >
                        <button
                            class="ds-icon-button"
                            :disabled="meta.current_page === 1"
                            aria-label="Halaman sebelumnya"
                            @click="load(meta.current_page - 1)"
                        >
                            <ChevronLeft aria-hidden="true" /></button
                        ><span>{{ meta.current_page }} / {{ meta.last_page }}</span
                        ><button
                            class="ds-icon-button"
                            :disabled="meta.current_page === meta.last_page"
                            aria-label="Halaman berikutnya"
                            @click="load(meta.current_page + 1)"
                        >
                            <ChevronRight aria-hidden="true" />
                        </button>
                    </nav>
                </template>
                <template v-else>
                    <button class="master-back" :disabled="saving" @click="close">
                        <ArrowLeft aria-hidden="true" />Kembali
                    </button>
                    <div class="master-heading">
                        <h1 id="master-form-title" tabindex="-1">
                            {{
                                selected
                                    ? 'Edit ' + title.toLowerCase()
                                    : 'Tambah ' + title.toLowerCase()
                            }}<small
                                v-if="selected && ['drivers', 'passengers'].includes(entity)"
                                >{{ selected.name }}</small
                            >
                        </h1>
                    </div>
                    <MasterDataState v-if="formLoading" status="loading" />
                    <form
                        v-else
                        class="master-form"
                        novalidate
                        :aria-busy="saving"
                        @submit.prevent="save"
                    >
                        <div
                            v-if="formError"
                            id="master-form-error"
                            class="master-error"
                            role="alert"
                            tabindex="-1"
                        >
                            <p>{{ formError }}</p>
                            <ul v-if="Object.keys(errors).length">
                                <li v-for="item in extraErrors" :key="item.key">
                                    <a
                                        v-if="item.target"
                                        :href="'#' + item.target"
                                        @click.prevent="focusError(item.target)"
                                        >{{ item.label }}</a
                                    >
                                    <span v-else>{{ item.messages[0] }}</span>
                                </li>
                            </ul>
                            <DesignSystemButton
                                v-if="!Object.keys(errors).length"
                                tone="quiet"
                                :disabled="saving"
                                @click="
                                    loadReferences()
                                        .then(() => (formError = ''))
                                        .catch((error) => (formError = apiMessage(error)))
                                "
                                >Muat ulang pilihan</DesignSystemButton
                            >
                        </div>
                        <fieldset :disabled="saving" class="master-form-grid">
                            <legend class="ds-sr-only">{{ title }}</legend>
                            <div
                                v-for="field in visibleFields"
                                :key="field.key"
                                class="ds-field"
                                :class="{ 'master-field-wide': field.type === 'textarea' }"
                            >
                                <label :for="'master-' + field.key" class="ds-label"
                                    >{{ field.label
                                    }}<span v-if="field.required" aria-hidden="true">
                                        *</span
                                    ></label
                                >
                                <PortalSelect
                                    v-if="field.source"
                                    :id="'master-' + field.key"
                                    v-model="form[field.key] as string"
                                    :required="field.required"
                                    :disabled="
                                        (field.key === 'role' && !!selected && role !== 'it') ||
                                        (entity === 'standards' &&
                                            field.key === 'passenger_id' &&
                                            !!selected)
                                    "
                                    :aria-invalid="!!errors[field.key]"
                                    :aria-describedby="
                                        errors[field.key] ? 'error-' + field.key : undefined
                                    "
                                    ><option v-if="!field.required" value="">Belum diatur</option>
                                    <option v-else value="" disabled>
                                        Pilih {{ field.label.toLowerCase() }}
                                    </option>
                                    <option
                                        v-for="option in options(field)"
                                        :key="option.id"
                                        :value="option.id"
                                        :disabled="option.disabled"
                                    >
                                        {{ option.label }}
                                    </option></PortalSelect
                                >
                                <textarea
                                    v-else-if="field.type === 'textarea'"
                                    :id="'master-' + field.key"
                                    v-model="form[field.key] as string"
                                    class="ds-input master-textarea"
                                    rows="3"
                                    :aria-invalid="!!errors[field.key]"
                                    :aria-describedby="
                                        errors[field.key] ? 'error-' + field.key : undefined
                                    "
                                />
                                <input
                                    v-else-if="field.type === 'checkbox'"
                                    :id="'master-' + field.key"
                                    v-model="form[field.key]"
                                    type="checkbox"
                                    class="master-checkbox"
                                />
                                <Input
                                    v-else
                                    :id="'master-' + field.key"
                                    v-model="form[field.key] as string | number"
                                    :type="field.type || 'text'"
                                    class="ds-input"
                                    :required="field.required"
                                    :step="field.type === 'number' ? '1' : undefined"
                                    :aria-invalid="!!errors[field.key]"
                                    :aria-describedby="
                                        errors[field.key] ? 'error-' + field.key : undefined
                                    "
                                />
                                <p
                                    v-if="errors[field.key]"
                                    :id="'error-' + field.key"
                                    class="ds-form-error"
                                >
                                    {{ errors[field.key]?.[0] }}
                                </p>
                                <p v-else-if="field.note" class="ds-section-note">
                                    {{ field.note }}
                                </p>
                            </div>
                            <PasswordField
                                v-if="entity === 'accounts' && !selected"
                                id="master-password"
                                v-model="initialPassword"
                                label="Password awal"
                                autocomplete="new-password"
                                note="Minimal 8 karakter."
                                :error="errors.password?.[0]"
                            />
                        </fieldset>
                        <p
                            v-if="entity === 'standards' && form.origin_type === 'MESS'"
                            class="ds-section-note mt-6"
                        >
                            Naik → Masuk · Turun → Pulang
                        </p>
                        <div class="master-form-actions">
                            <DesignSystemButton type="submit" :busy="saving"
                                >Simpan</DesignSystemButton
                            ><DesignSystemButton tone="secondary" :disabled="saving" @click="close"
                                >Batal</DesignSystemButton
                            >
                        </div>
                    </form>
                </template>
            </main>
        </div>
    </div>
</template>

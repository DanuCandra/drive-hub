<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import {
    ArrowRight,
    ArrowUpRight,
    Bell,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Clock3,
    Download,
    History,
    Search,
    ShieldCheck,
    SlidersHorizontal,
    UserRound,
    Users,
    AlertCircle,
} from '@lucide/vue';
import AdminNavigation from '@/components/app/AdminNavigation.vue';
import AdminTrendChart from '@/components/app/AdminTrendChart.vue';
import {
    adminAccounts,
    adminAudit,
    adminReviewLabels,
    adminRoleLabels,
    adminSessions,
    activityTrend,
    formatMinutes,
    workweekTrend,
    type DashboardRole,
} from '@/mocks/admin-dashboard';
import '../../../css/admin-dashboard.css';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const role = computed<DashboardRole>(() =>
    route.query.role === 'it' || (!route.query.role && auth.account?.role === 'it') ? 'it' : 'ga',
);
const profile = computed(() => ({
    name: auth.account?.name ?? '',
    initials: (auth.account?.name ?? '')
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0] ?? '')
        .join('')
        .toUpperCase(),
}));
const pendingCount = adminSessions.filter(
    (row) => row.state === 'completed' && row.review !== 'verified',
).length;
const summary = computed(() =>
    role.value === 'ga'
        ? [
              {
                  label: 'Sesi hari ini',
                  value: String(adminSessions.length).padStart(2, '0'),
                  icon: Users,
                  tone: 'blue',
              },
              {
                  label: 'Berlangsung',
                  value: String(
                      adminSessions.filter((row) => row.state === 'ongoing').length,
                  ).padStart(2, '0'),
                  icon: Clock3,
                  tone: 'amber',
              },
              {
                  label: 'Perlu diperiksa',
                  value: String(pendingCount).padStart(2, '0'),
                  icon: ClipboardCheck,
                  tone: 'coral',
              },
              {
                  label: 'Waktu diakui',
                  value: formatMinutes(
                      adminSessions.reduce((sum, row) => sum + (row.recognizedMinutes ?? 0), 0),
                  ),
                  icon: CheckCircle2,
                  tone: 'green',
              },
          ]
        : [
              {
                  label: 'Total akun',
                  value: String(adminAccounts.length),
                  icon: Users,
                  tone: 'blue',
              },
              {
                  label: 'Akun aktif',
                  value: String(adminAccounts.filter((row) => row.active).length),
                  icon: UserRound,
                  tone: 'green',
              },
              { label: 'Role', value: '04', icon: ShieldCheck, tone: 'coral' },
              {
                  label: 'Aktivitas hari ini',
                  value: String(activityTrend.at(-1)?.activity ?? 0),
                  icon: History,
                  tone: 'amber',
              },
          ],
);
const chartPoints = computed(() =>
    role.value === 'ga'
        ? workweekTrend.map((point) => ({
              label: point.label,
              primary: point.recognized,
              secondary: point.automatic,
          }))
        : activityTrend.map((point) => ({
              label: point.label,
              primary: point.activity,
              secondary: point.changes,
          })),
);
const statusSegments = computed(() =>
    role.value === 'ga'
        ? [
              {
                  label: 'Diverifikasi',
                  count: adminSessions.filter((row) => row.review === 'verified').length,
                  tone: 'green',
                  key: 'verified',
              },
              {
                  label: 'Menunggu',
                  count: adminSessions.filter((row) => row.review === 'pending').length,
                  tone: 'blue',
                  key: 'pending',
              },
              {
                  label: 'Perlu ditinjau',
                  count: adminSessions.filter((row) => row.review === 'attention').length,
                  tone: 'coral',
                  key: 'attention',
              },
          ]
        : (['driver', 'user', 'ga', 'it'] as const).map((value, index) => ({
              label: adminRoleLabels[value],
              count: adminAccounts.filter((row) => row.role === value).length,
              tone: ['blue', 'green', 'coral', 'amber'][index],
              key: value,
          })),
);
const segmentTotal = computed(() =>
    statusSegments.value.reduce((sum, item) => sum + item.count, 0),
);
const accountPreview = [
    ...adminAccounts.filter((row) => row.role === 'it'),
    ...adminAccounts.filter((row) => row.role === 'ga'),
    ...adminAccounts.filter((row) => row.role === 'driver').slice(0, 2),
    ...adminAccounts.filter((row) => row.role === 'user').slice(0, 2),
];
function switchRole(value: DashboardRole): void {
    void router.replace({ query: { ...route.query, role: value } });
}
</script>

<template>
    <div class="ds-preview admin-app">
        <a class="admin-skip" href="#main-content">Lewati ke konten</a>
        <aside class="admin-sidebar">
            <AdminNavigation
                :role="role"
                active="overview"
                :pending="pendingCount"
                :profile-name="profile.name"
                :profile-initials="profile.initials"
                :profile-role="auth.account?.role === 'it' ? 'it' : 'ga'"
            />
        </aside>
        <div class="admin-workspace">
            <header class="admin-topbar">
                <span class="admin-workspace-name"
                    ><span class="admin-workspace-dot" />{{
                        role === 'ga' ? 'General Affairs' : 'Administrasi IT'
                    }}</span
                >
                <div class="flex items-center gap-4">
                    <div class="admin-role-switch" aria-label="Pilihan rancangan dashboard">
                        <button :aria-pressed="role === 'ga'" @click="switchRole('ga')">GA</button
                        ><button :aria-pressed="role === 'it'" @click="switchRole('it')">IT</button>
                    </div>
                    <span class="admin-topbar-divider" /><span
                        class="admin-bell-sample"
                        aria-label="Notifikasi"
                        ><Bell aria-hidden="true" /><span
                    /></span>
                </div>
            </header>
            <main id="main-content" class="admin-content" tabindex="-1">
                <div class="admin-page-heading">
                    <h1>Ringkasan</h1>
                    <div class="admin-page-actions">
                        <span class="admin-date-control"
                            ><CalendarDays aria-hidden="true" />20 November 2026<ChevronDown
                                aria-hidden="true" /></span
                        ><span class="admin-export-sample"
                            ><Download aria-hidden="true" />Ekspor</span
                        >
                    </div>
                </div>
                <dl class="admin-summary">
                    <div v-for="metric in summary" :key="metric.label" class="admin-metric">
                        <div class="admin-metric-label">
                            <dt>{{ metric.label }}</dt>
                            <component
                                :is="metric.icon"
                                :class="`admin-ink-${metric.tone}`"
                                aria-hidden="true"
                            />
                        </div>
                        <dd>{{ metric.value }}</dd>
                    </div>
                </dl>
                <div class="admin-analytics-grid">
                    <section class="admin-panel admin-chart-panel" aria-labelledby="trend-heading">
                        <div class="admin-panel-heading">
                            <div>
                                <h2 id="trend-heading">
                                    {{ role === 'ga' ? 'Waktu kerja' : 'Aktivitas sistem' }}
                                </h2>
                                <p>16–20 November 2026</p>
                            </div>
                            <span class="admin-period-label">Minggu ini</span>
                        </div>
                        <AdminTrendChart
                            :key="role"
                            :points="chartPoints"
                            :primary-label="role === 'ga' ? 'Diakui' : 'Aktivitas'"
                            :secondary-label="role === 'ga' ? 'Otomatis' : 'Perubahan'"
                            :unit="role === 'ga' ? 'jam' : 'aksi'"
                            :variant="role === 'ga' ? 'line' : 'bar'"
                        />
                    </section>
                    <section
                        class="admin-panel admin-distribution"
                        aria-labelledby="distribution-heading"
                    >
                        <div class="admin-panel-heading">
                            <h2 id="distribution-heading">
                                {{ role === 'ga' ? 'Status absensi' : 'Komposisi akun' }}
                            </h2>
                            <component
                                :is="role === 'ga' ? ClipboardCheck : Users"
                                class="admin-section-icon"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="admin-distribution-total">
                            <strong>{{
                                role === 'ga' ? adminSessions.length : adminAccounts.length
                            }}</strong><span>{{
                                role === 'ga' ? 'sesi hari ini' : 'akun terdaftar'
                            }}</span>
                        </div>
                        <div class="admin-stacked-bar" aria-hidden="true">
                            <span
                                v-for="item in statusSegments"
                                :key="item.key"
                                :class="`admin-fill-${item.tone}`"
                                :style="{ width: `${(item.count / segmentTotal) * 100}%` }"
                            />
                        </div>
                        <div class="admin-distribution-legend">
                            <div v-for="item in statusSegments" :key="item.key">
                                <span
                                    :class="['admin-legend-dot', `admin-fill-${item.tone}`]"
                                /><span>{{ item.label }}</span
                                ><strong>{{ item.count }}</strong>
                            </div>
                        </div>
                        <span class="admin-text-action-sample"
                            >{{ role === 'ga' ? 'Buka absensi' : 'Kelola akun'
                            }}<ArrowUpRight aria-hidden="true"
                        /></span>
                    </section>
                </div>
                <section class="admin-panel admin-records" aria-labelledby="records-heading">
                    <div class="admin-records-heading">
                        <h2 id="records-heading">
                            {{ role === 'it' ? 'Akun' : 'Absensi hari ini'
                            }}<span>{{
                                role === 'it' ? adminAccounts.length : adminSessions.length
                            }}</span>
                        </h2>
                        <span class="admin-text-action-sample"
                            >Lihat semua<ArrowUpRight aria-hidden="true"
                        /></span>
                    </div>
                    <div class="admin-table-toolbar">
                        <div v-if="role === 'ga'" class="admin-table-tabs">
                            <span class="is-current">Semua</span
                            ><span>Perlu ditinjau<span class="admin-tab-count">2</span></span
                            ><span>Diverifikasi</span>
                        </div>
                        <span v-else class="admin-filter-sample"
                            ><SlidersHorizontal aria-hidden="true" />Semua role<ChevronDown
                                aria-hidden="true" /></span
                        ><span class="admin-search-sample"
                            ><Search aria-hidden="true" />{{
                                role === 'it' ? 'Cari nama atau NIK' : 'Cari driver atau user'
                            }}</span
                        >
                    </div>
                    <div class="admin-table-scroll" tabindex="0" aria-label="Tabel ringkasan">
                        <table>
                            <caption class="ds-sr-only">
                                {{
                                    role === 'it' ? 'Daftar akun contoh' : 'Absensi driver contoh'
                                }}
                            </caption>
                            <thead>
                                <tr v-if="role === 'it'">
                                    <th scope="col">Nama</th>
                                    <th scope="col">NIK</th>
                                    <th scope="col">Role</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Aktivitas terakhir</th>
                                    <th scope="col"><span class="ds-sr-only">Detail</span></th>
                                </tr>
                                <tr v-else>
                                    <th scope="col">Driver / User</th>
                                    <th scope="col">Kendaraan</th>
                                    <th scope="col">Layanan</th>
                                    <th scope="col">Masuk</th>
                                    <th scope="col">Pulang</th>
                                    <th scope="col">Waktu diakui</th>
                                    <th scope="col">Status</th>
                                    <th scope="col"><span class="ds-sr-only">Detail</span></th>
                                </tr>
                            </thead>
                            <tbody v-if="role === 'it'">
                                <tr v-for="(row, index) in accountPreview" :key="row.id">
                                    <td>
                                        <div class="admin-person">
                                            <span
                                                :class="[
                                                    'admin-avatar',
                                                    `admin-avatar-${index % 4}`,
                                                ]"
                                                >{{ row.initials }}</span><strong>{{
                                                row.name
                                            }}</strong>
                                        </div>
                                    </td>
                                    <td class="admin-numeric">{{ row.nik }}</td>
                                    <td>
                                        <span
                                            class="admin-role-tag"
                                            :class="`admin-role-${row.role}`"
                                            >{{ adminRoleLabels[row.role] }}</span
                                        >
                                    </td>
                                    <td>
                                        <span
                                            class="admin-status"
                                            :class="
                                                row.active
                                                    ? 'admin-status-green'
                                                    : 'admin-status-muted'
                                            "
                                            ><span />{{ row.active ? 'Aktif' : 'Nonaktif' }}</span
                                        >
                                    </td>
                                    <td class="admin-muted">{{ row.lastActive }}</td>
                                    <td>
                                        <ChevronRight
                                            class="admin-row-chevron"
                                            aria-hidden="true"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                            <tbody v-else>
                                <tr v-for="(row, index) in adminSessions.slice(0, 6)" :key="row.id">
                                    <td>
                                        <div class="admin-person">
                                            <span
                                                :class="[
                                                    'admin-avatar',
                                                    `admin-avatar-${index % 4}`,
                                                ]"
                                                >{{ row.initials }}</span><span
                                                ><strong>{{ row.driver }}</strong
                                                ><small>{{ row.user }}</small></span
                                            >
                                        </div>
                                    </td>
                                    <td class="admin-plate">{{ row.vehicle }}</td>
                                    <td>
                                        <span class="admin-route"
                                            ><span>{{ row.origin }}</span
                                            ><ArrowRight aria-hidden="true" /><span>{{
                                                row.destination
                                            }}</span></span
                                        >
                                    </td>
                                    <td class="admin-numeric">{{ row.startAt }}</td>
                                    <td class="admin-numeric">{{ row.endAt ?? '—' }}</td>
                                    <td class="admin-numeric admin-time">
                                        {{ formatMinutes(row.recognizedMinutes) }}
                                    </td>
                                    <td>
                                        <span
                                            class="admin-status"
                                            :class="`admin-status-${row.review === 'verified' ? 'green' : row.review === 'attention' ? 'coral' : 'amber'}`"
                                            ><component
                                                :is="
                                                    row.review === 'verified'
                                                        ? CheckCircle2
                                                        : row.review === 'attention'
                                                          ? AlertCircle
                                                          : Clock3
                                                "
                                                aria-hidden="true"
                                            />{{ adminReviewLabels[row.review] }}</span
                                        >
                                    </td>
                                    <td>
                                        <ChevronRight
                                            class="admin-row-chevron"
                                            aria-hidden="true"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="admin-pagination">
                        <span
                            >1–6 dari
                            {{ role === 'it' ? adminAccounts.length : adminSessions.length }}</span
                        >
                        <div>
                            <ChevronLeft aria-hidden="true" /><span class="admin-page-number"
                                >1</span
                            ><span>2</span><span v-if="role === 'it'">3</span
                            ><ChevronRight aria-hidden="true" />
                        </div>
                    </div>
                </section>
                <section v-if="role === 'it'" class="admin-panel admin-activity-panel">
                    <div class="admin-panel-heading">
                        <h2>Aktivitas terbaru</h2>
                        <span class="admin-text-action-sample"
                            >Buka audit log<ArrowUpRight aria-hidden="true"
                        /></span>
                    </div>
                    <div class="admin-activity-list">
                        <div v-for="item in adminAudit.slice(0, 3)" :key="item.id">
                            <span class="admin-activity-icon"
                                ><component
                                    :is="
                                        item.kind === 'account'
                                            ? UserRound
                                            : item.kind === 'review'
                                              ? ClipboardCheck
                                              : History
                                    "
                                    aria-hidden="true" /></span
                            ><span
                                ><strong>{{ item.action }}</strong
                                ><small>{{ item.actor }} · {{ item.target }}</small></span
                            ><time>{{ item.at }}</time>
                        </div>
                    </div>
                </section>
                <footer class="admin-page-footer">
                    <span>AST Indonesia</span><span>Data contoh</span>
                </footer>
            </main>
        </div>
    </div>
</template>

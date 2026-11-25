<?php

namespace App;

use App\Models\AttendanceNote;
use App\Models\AttendanceReview;
use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceConfirmation;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AttendanceEngine
{
    public const array RELATIONS = [
        'driver.user', 'services.passenger.user', 'services.vehicle',
        'services.confirmations', 'notes', 'revisions', 'reviews',
    ];

    public function __construct(private AttendanceCalculator $calculator) {}

    /** @return Builder<WorkSession> */
    public function query(User $actor): Builder
    {
        $actor = $this->activeActor($actor);
        $query = WorkSession::query()->with(self::RELATIONS);
        if ($actor->role === 'driver') {
            return $query->whereHas('driver', fn (Builder $driver) => $driver->where('user_id', $actor->id));
        }
        Gate::forUser($actor)->authorize('attendance.view');

        return $query;
    }

    /** @return Builder<WorkSessionService> */
    public function servicesForUser(User $actor): Builder
    {
        $actor = $this->activeActor($actor);
        abort_unless($actor->role === 'user', 403);

        return WorkSessionService::query()
            ->whereHas('passenger', fn (Builder $passenger) => $passenger->where('user_id', $actor->id))
            ->with(['passenger.user', 'vehicle', 'confirmations', 'workSession.driver.user',
                'workSession.services.passenger', 'workSession.services.confirmations',
                'workSession.revisions', 'workSession.reviews']);
    }

    public function canStartReturn(WorkSession $session): bool
    {
        $session->loadMissing(['services.passenger', 'services.confirmations', 'revisions', 'reviews']);
        if ($this->confirmation($session, 'departure')) {
            return true;
        }

        return $session->recognized_start_at !== null
            && $session->reviews->contains('action', 'exceptional_start_authorized')
            && $session->revisions->contains(fn (AttendanceRevision $revision): bool => ($revision->evidence['authorize_departure'] ?? false) === true);
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): WorkSession
    {
        return $this->transaction($actor, function (User $actor) use ($data): WorkSession {
            $driver = $this->driver($actor);
            $date = CarbonImmutable::now('Asia/Jakarta')->toDateString();
            $session = WorkSession::query()->where('driver_id', $driver->id)
                ->where('status', '!=', 'completed')->orderBy('service_date')->orderBy('id')->lockForUpdate()->first()
                ?? WorkSession::query()->where('driver_id', $driver->id)
                    ->whereDate('service_date', $date)->lockForUpdate()->first();
            if ($session) {
                $session->load(self::RELATIONS);
                $departure = $session->services->firstWhere('phase', 'departure');
                abort_unless($departure && $departure->passenger_id === (int) $data['passenger_id']
                    && $departure->vehicle_id === (int) $data['vehicle_id']
                    && $departure->origin_type === $data['origin_type'], 409,
                    'Masih ada sesi untuk dilanjutkan. Muat ulang layanan.');

                return $session;
            }
            $session = WorkSession::create([
                'driver_id' => $driver->id, 'service_date' => $date,
                'timezone' => 'Asia/Jakarta', 'status' => 'pending_departure',
                'review_status' => 'unreviewed', 'created_by_user_id' => $actor->id,
                'formula_version' => 'v5', 'lock_version' => 0,
            ]);
            $this->saveSelection($actor, $session, 'departure', $data);
            $this->recalculate($actor, $session);
            $this->audit($actor, $session, 'session.created', []);

            return $session->load(self::RELATIONS);
        });
    }

    /** @param array<string, mixed> $data */
    public function selectService(User $actor, int $sessionId, string $phase, array $data): WorkSession
    {
        return $this->transaction($actor, function (User $actor) use ($sessionId, $phase, $data): WorkSession {
            $session = $this->ownedSession($actor, $sessionId);
            $this->version($session, $data);
            $this->editable($session);
            $session->load(self::RELATIONS);
            abort_unless(in_array($phase, ['departure', 'return'], true), 404);
            abort_if($this->confirmation($session, $phase) !== null, 409, 'Fase sudah dikonfirmasi.');
            if ($phase === 'departure') {
                abort_if($session->services->contains('phase', 'return')
                    || $session->revisions->isNotEmpty(), 409, 'Layanan berangkat sudah menjadi dasar absensi.');
            } else {
                abort_unless($this->canStartReturn($session), 409, 'Selesaikan Berangkat atau tunggu pengesahan petugas.');
            }
            $this->saveSelection($actor, $session, $phase, $data);
            $this->recalculate($actor, $session);

            return $session->load(self::RELATIONS);
        });
    }

    /** @param array<string, mixed> $data */
    public function confirm(User $actor, int $serviceId, array $data): ServiceConfirmation
    {
        return $this->transaction($actor, function (User $actor) use ($serviceId, $data): ServiceConfirmation {
            abort_unless($actor->role === 'user', 403);
            $visible = WorkSessionService::query()->whereHas('passenger',
                fn (Builder $passenger) => $passenger->where('user_id', $actor->id))->findOrFail($serviceId);
            $session = WorkSession::query()->lockForUpdate()->findOrFail($visible->work_session_id);
            $service = WorkSessionService::query()->lockForUpdate()->findOrFail($serviceId);
            abort_unless($service->passenger()->where('user_id', $actor->id)->exists(), 404);
            $key = mb_strtolower($data['idempotency_key']);
            $existing = ServiceConfirmation::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_unless($existing->confirmed_by_user_id === $actor->id
                    && $existing->work_session_service_id === $service->id, 409, 'Identitas konfirmasi sudah digunakan.');
                abort_unless($this->sameLocation($existing, $data['location'] ?? ['status' => 'unavailable']),
                    409, 'Isi konfirmasi berbeda dari pengiriman sebelumnya.');

                return $existing->load('service');
            }
            $this->version($session, $data);
            $this->editable($session);
            abort_if($service->confirmations()->exists(), 409, 'Konfirmasi sudah tercatat.');
            $session->load(self::RELATIONS);
            if ($service->phase === 'return') {
                abort_unless($this->canStartReturn($session), 409, 'Selesaikan Berangkat atau tunggu pengesahan petugas.');
            }
            $now = CarbonImmutable::now('UTC');
            $departureEvidence = $this->confirmation($session, 'departure');
            $start = $departureEvidence?->confirmed_at ?? $session->recognized_start_at;
            abort_if($service->phase === 'return' && $start && $now->isBefore($start), 422,
                'Waktu turun tidak boleh sebelum waktu mulai.');
            abort_if($now->isBefore($service->selected_at), 422, 'Waktu konfirmasi tidak boleh sebelum pemilihan layanan.');
            $location = $data['location'] ?? ['status' => 'unavailable'];
            $confirmation = ServiceConfirmation::create([
                'work_session_service_id' => $service->id, 'confirmed_by_user_id' => $actor->id,
                'confirmation_type' => $service->phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF',
                'idempotency_key' => $key, 'confirmed_at' => $now, 'received_at' => $now,
                'location_status' => $location['status'],
                'latitude' => $location['latitude'] ?? null, 'longitude' => $location['longitude'] ?? null,
                'accuracy_meters' => $location['accuracy_meters'] ?? null,
                'location_captured_at' => $location['captured_at'] ?? null,
            ]);
            $this->recalculate($actor, $session);
            $this->audit($actor, $confirmation, 'user.confirmed', []);

            return $confirmation->load('service');
        });
    }

    /** @param array<string, mixed> $data */
    public function addNote(User $actor, int $sessionId, array $data): WorkSession
    {
        return $this->transaction($actor, function (User $actor) use ($sessionId, $data): WorkSession {
            $session = $this->ownedSession($actor, $sessionId);
            $this->version($session, $data);
            $this->unverified($session);
            $before = $session->getAttributes();
            abort_unless($session->services()->where('phase', $data['phase'])->exists(), 422, 'Fase layanan belum tersedia.');
            $note = AttendanceNote::create([
                'work_session_id' => $session->id, 'author_user_id' => $actor->id,
                'phase' => $data['phase'], 'body' => $data['body'], 'created_at' => CarbonImmutable::now('UTC'),
            ]);
            $session->review_status = 'needs_review';
            $this->advanceVersion($session);
            $session->save();
            $this->audit($actor, $note, 'note.added', []);
            $this->audit($actor, $session, 'session.noted', $before);

            return $session->load(self::RELATIONS);
        });
    }

    /** @param array<string, mixed> $data */
    public function revise(User $actor, int $sessionId, array $data): WorkSession
    {
        $data['reason'] ??= '';

        return $this->transaction($actor, function (User $actor) use ($sessionId, $data): WorkSession {
            Gate::forUser($actor)->authorize('attendance.view');
            Gate::forUser($actor)->authorize('attendance.edit');
            $session = WorkSession::query()->lockForUpdate()->findOrFail($sessionId);
            $this->version($session, $data);
            $this->unverified($session);
            $session->load(self::RELATIONS);
            abort_unless($session->services->contains('phase', 'departure'), 422, 'Layanan berangkat belum tersedia.');
            $before = $session->getAttributes();
            $changed = [];
            foreach (['recognized_start_at', 'recognized_end_at'] as $field) {
                if (isset($data[$field])) {
                    $time = CarbonImmutable::parse($data[$field])->utc();
                    if ($time->isFuture()) {
                        throw ValidationException::withMessages([$field => 'Waktu koreksi tidak boleh di masa depan.']);
                    }
                    $session->{$field} = $time;
                    $changed[] = $field;
                }
            }
            if (in_array('recognized_end_at', $changed, true)) {
                abort_unless($session->services->contains('phase', 'return') && $this->canStartReturn($session),
                    422, 'Layanan pulang belum dibuka atau belum dipilih.');
            }
            $authorized = ($data['authorize_departure'] ?? false) === true;
            if ($authorized) {
                Gate::forUser($actor)->authorize('attendance.review');
                abort_unless(in_array('recognized_start_at', $changed, true)
                    && $session->services->contains('phase', 'departure')
                    && ! $this->confirmation($session, 'departure'), 422, 'Pengesahan memerlukan waktu masuk dan konfirmasi naik yang belum ada.');
            }
            $duration = $this->recognizedCalculation($session);
            $revision = AttendanceRevision::create([
                'work_session_id' => $session->id, 'revised_by_user_id' => $actor->id,
                'revision_number' => ($session->revisions->max('revision_number') ?? 0) + 1,
                'before_start_at' => $before['recognized_start_at'], 'before_end_at' => $before['recognized_end_at'],
                'before_duration_minutes' => $before['recognized_duration_minutes'],
                'after_start_at' => $session->recognized_start_at, 'after_end_at' => $session->recognized_end_at,
                'after_duration_minutes' => $this->integerDuration($duration['duration_minutes']), 'reason' => $data['reason'],
                'evidence' => ['changed_fields' => $changed, 'authorize_departure' => $authorized,
                    'description' => $data['evidence'] ?? null],
                'revised_at' => CarbonImmutable::now('UTC'),
            ]);
            if ($authorized) {
                AttendanceReview::create([
                    'work_session_id' => $session->id, 'reviewed_by_user_id' => $actor->id,
                    'action' => 'exceptional_start_authorized', 'previous_status' => $session->review_status,
                    'new_status' => 'needs_review', 'reason' => $data['reason'], 'reviewed_at' => CarbonImmutable::now('UTC'),
                ]);
            }
            $session->review_status = 'needs_review';
            $session->save();
            $this->recalculate($actor, $session);
            $this->audit($actor, $revision, 'recognized.revised', [], $data['reason']);
            $this->audit($actor, $session, $authorized ? 'departure.authorized' : 'session.corrected', $before, $data['reason']);

            return $session->load(self::RELATIONS);
        });
    }

    /** @param array<string, mixed> $data */
    public function review(User $actor, int $sessionId, array $data): WorkSession
    {
        $data['reason'] ??= '';

        return $this->transaction($actor, function (User $actor) use ($sessionId, $data): WorkSession {
            Gate::forUser($actor)->authorize('attendance.view');
            Gate::forUser($actor)->authorize('attendance.review');
            $session = WorkSession::query()->lockForUpdate()->findOrFail($sessionId);
            $this->version($session, $data);
            $before = $session->getAttributes();
            $previous = $session->review_status;
            if ($data['action'] === 'verified') {
                $session->load(self::RELATIONS);
                abort_unless($session->services->contains('phase', 'departure')
                    && $session->services->contains('phase', 'return') && $this->canStartReturn($session),
                    422, 'Dasar layanan belum lengkap.');
                abort_unless($session->recognized_start_at && $session->recognized_end_at, 422, 'Waktu kerja belum lengkap.');
                $this->recognizedCalculation($session);
                abort_if($previous === 'verified', 409, 'Absensi sudah diverifikasi.');
                $session->review_status = 'verified';
            } elseif ($data['action'] === 'reopened') {
                abort_unless($previous === 'verified', 409, 'Absensi belum diverifikasi.');
                $session->review_status = 'needs_review';
            }
            $review = AttendanceReview::create([
                'work_session_id' => $session->id, 'reviewed_by_user_id' => $actor->id, 'action' => $data['action'],
                'previous_status' => $previous, 'new_status' => $session->review_status,
                'reason' => $data['reason'], 'reviewed_at' => CarbonImmutable::now('UTC'),
            ]);
            $this->advanceVersion($session);
            $session->save();
            $this->audit($actor, $review, 'review.'.$data['action'], [], $data['reason']);
            $this->audit($actor, $session, 'session.reviewed', $before, $data['reason']);

            return $session->load(self::RELATIONS);
        });
    }

    /** @param array<string, mixed> $data */
    private function saveSelection(User $actor, WorkSession $session, string $phase, array $data): void
    {
        $passenger = Passenger::query()->with('user')
            ->whereHas('user', fn (Builder $user) => $user->where('is_active', true)->where('role', 'user'))
            ->find($data['passenger_id']);
        $vehicle = Vehicle::query()->where('is_active', true)->find($data['vehicle_id']);
        if (! $passenger || ! $vehicle) {
            throw ValidationException::withMessages([! $passenger ? 'passenger_id' : 'vehicle_id' => 'Pilihan sudah tidak tersedia.']);
        }
        if ($phase === 'departure' && $passenger->default_origin_type !== $data['origin_type']) {
            throw ValidationException::withMessages(['passenger_id' => 'User harus sesuai kelompok AST/MESS yang dipilih.']);
        }
        $service = $session->services()->where('phase', $phase)->first() ?? new WorkSessionService;
        $before = $service->getAttributes();
        $keepStandard = $service->exists && $service->passenger_id === $passenger->id
            && ($phase === 'return' || $service->origin_type === $data['origin_type']);
        $values = [
            'work_session_id' => $session->id, 'phase' => $phase,
            'passenger_id' => $passenger->id, 'vehicle_id' => $vehicle->id,
            'origin_type' => $phase === 'departure' ? $data['origin_type'] : null,
            'destination_type' => $phase === 'return' ? $data['destination_type'] : null,
            'selected_by_user_id' => $actor->id, 'selected_at' => CarbonImmutable::now('UTC'),
        ];
        if (! $keepStandard) {
            $date = $session->service_date->toDateString();
            $standards = ServiceStandard::query()->where('passenger_id', $passenger->id)
                ->where('origin_type', $passenger->default_origin_type)->where('is_active', true)
                ->orderByDesc('version')->limit(2)->get();
            if ($standards->count() > 1) {
                throw ValidationException::withMessages(['passenger_id' => 'Periode standar waktu bertumpang tindih. Minta petugas memperbaikinya.']);
            }
            $standard = $standards->first();
            $values += [
                'service_standard_id' => $standard?->id, 'standard_version' => $standard?->version,
                'standard_pickup_at' => $standard
                    ? CarbonImmutable::parse($date.' '.$standard->pickup_time, 'Asia/Jakarta')->utc() : null,
                'standard_outbound_minutes' => $standard?->outbound_minutes,
                'standard_return_minutes' => $standard?->return_minutes,
                'selection_snapshot' => ['passenger_name' => $passenger->user->name,
                    'driver_name' => $session->driver->user->name, 'user_group' => $passenger->default_origin_type],
            ];
        }
        $snapshot = $values['selection_snapshot'] ?? $service->selection_snapshot ?? [];
        $values['selection_snapshot'] = array_merge($snapshot, [
            'plate_number' => $vehicle->plate_number, 'vehicle_name' => $vehicle->name,
        ]);
        $service->fill($values)->save();
        $this->audit($actor, $service, 'service.selected', $before);
    }

    private function recalculate(User $actor, WorkSession $session): void
    {
        $before = $session->getAttributes();
        $session->load(self::RELATIONS);
        $departure = $session->services->firstWhere('phase', 'departure');
        $return = $session->services->firstWhere('phase', 'return');
        try {
            $calculated = $this->calculator->calculate(
                $departure?->origin_type ?? 'MESS', $this->confirmation($session, 'departure')?->confirmed_at,
                $departure?->standard_outbound_minutes, $return?->destination_type ?? 'MESS',
                $this->confirmation($session, 'return')?->confirmed_at, $return?->standard_return_minutes,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['time' => $exception->getMessage()]);
        }
        $session->calculated_start_at = $calculated['start_at'];
        $session->calculated_end_at = $calculated['end_at'];
        $session->calculated_duration_minutes = $this->integerDuration($calculated['duration_minutes']);
        $session->calculated_at = CarbonImmutable::now('UTC');
        foreach (['start', 'end'] as $part) {
            $field = 'recognized_'.$part.'_at';
            $overridden = $session->revisions->contains(fn (AttendanceRevision $revision): bool => in_array($field, $revision->evidence['changed_fields'] ?? [], true));
            if (! $overridden) {
                $session->{$field} = $calculated[$part.'_at'];
            }
        }
        $recognized = $this->recognizedCalculation($session);
        $session->recognized_duration_minutes = $this->integerDuration($recognized['duration_minutes']);
        $session->formula_version = 'v5';
        $session->status = $session->recognized_start_at && $session->recognized_end_at
            ? 'completed' : ($this->canStartReturn($session) ? 'active' : 'pending_departure');
        if ($session->review_status !== 'needs_review'
            && (($this->confirmation($session, 'departure') && ! $session->calculated_start_at)
                || ($this->confirmation($session, 'return') && ! $session->calculated_end_at))) {
            $session->review_status = 'needs_review';
        }
        $this->advanceVersion($session);
        $session->save();
        $this->audit($actor, $session, 'session.recalculated', $before);
    }

    /** @return array{start_at: ?\DateTimeImmutable, end_at: ?\DateTimeImmutable, duration_seconds: ?float, duration_minutes: ?int} */
    private function recognizedCalculation(WorkSession $session): array
    {
        try {
            return $this->calculator->calculate('MESS', $session->recognized_start_at, null,
                'MESS', $session->recognized_end_at, null);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['recognized_end_at' => $exception->getMessage()]);
        }
    }

    private function integerDuration(?int $minutes): ?int
    {
        if ($minutes !== null && $minutes > 2147483647) {
            throw ValidationException::withMessages(['time' => 'Durasi melebihi kapasitas penyimpanan.']);
        }

        return $minutes;
    }

    /** @param array<string, mixed> $location */
    private function sameLocation(ServiceConfirmation $confirmation, array $location): bool
    {
        if ($confirmation->location_status !== $location['status']) {
            return false;
        }
        foreach (['latitude' => 7, 'longitude' => 7, 'accuracy_meters' => 2] as $field => $precision) {
            $value = isset($location[$field]) ? number_format((float) $location[$field], $precision, '.', '') : null;
            if ($confirmation->{$field} !== $value) {
                return false;
            }
        }
        $captured = isset($location['captured_at'])
            ? CarbonImmutable::parse($location['captured_at'])->utc()->format('Y-m-d H:i:s.u') : null;

        return $confirmation->location_captured_at?->format('Y-m-d H:i:s.u') === $captured;
    }

    private function confirmation(WorkSession $session, string $phase): ?ServiceConfirmation
    {
        $service = $session->services->firstWhere('phase', $phase);
        $kind = $phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF';

        return $service?->confirmations->first(fn (ServiceConfirmation $confirmation): bool => $confirmation->confirmation_type === $kind
            && $confirmation->confirmed_by_user_id === $service->passenger->user_id);
    }

    private function driver(User $actor): Driver
    {
        abort_unless($actor->role === 'driver', 403);

        return Driver::query()->where('user_id', $actor->id)->lockForUpdate()->firstOrFail();
    }

    private function ownedSession(User $actor, int $sessionId): WorkSession
    {
        $driver = $this->driver($actor);

        return WorkSession::query()->where('driver_id', $driver->id)->lockForUpdate()->findOrFail($sessionId);
    }

    /** @param array<string, mixed> $data */
    private function version(WorkSession $session, array $data): void
    {
        abort_unless($session->lock_version === (int) $data['lock_version'], 409,
            'Layanan telah berubah. Muat ulang sebelum menyimpan.');
    }

    private function unverified(WorkSession $session): void
    {
        abort_if($session->review_status === 'verified', 409, 'Minta petugas membuka kembali absensi sebelum mengubah data.');
    }

    private function editable(WorkSession $session): void
    {
        $this->unverified($session);
        abort_if($session->status === 'completed', 409, 'Sesi sudah selesai.');
    }

    private function advanceVersion(WorkSession $session): void
    {
        abort_if($session->lock_version >= 2147483647, 409, 'Versi layanan melebihi batas.');
        $session->lock_version++;
    }

    private function activeActor(User $actor): User
    {
        $actor = User::query()->findOrFail($actor->id);
        abort_unless($actor->is_active, 403);

        return $actor;
    }

    /** @template T of Model
     * @param  Closure(User): T  $operation
     * @return T
     */
    private function transaction(User $actor, Closure $operation): Model
    {
        try {
            return DB::transaction(function () use ($actor, $operation): Model {
                User::query()->where('role', 'it')->orderBy('id')->lockForUpdate()->get(['id']);
                $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
                abort_unless($actor->is_active, 403);

                return $operation($actor);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Data baru saja berubah. Muat ulang untuk melihat hasil terakhir.');
        }
    }

    /** @param array<string, mixed> $before */
    private function audit(User $actor, Model $record, string $action, array $before, ?string $reason = null): void
    {
        AuditLog::create([
            'actor_user_id' => $actor->id, 'actor_role' => $actor->role,
            'action' => 'attendance.'.$action, 'subject_type' => $record::class, 'subject_id' => $record->id,
            'before_values' => $before ?: null, 'after_values' => $record->getAttributes(),
            'reason' => $reason, 'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 1000),
            'occurred_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}

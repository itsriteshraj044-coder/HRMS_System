@php
    // Ask the browser for a location only when the punch policy can use a geofence.
    $needsGeo = app(\App\Services\Time\AttendancePolicy::class)->settings()['mode'] === 'site'
        && \App\Models\AttendanceSite::query()->where('is_active', true)->whereNotNull('latitude')->exists();
@endphp
<form method="POST" action="{{ route('tenant.attendance.punch') }}" class="{{ $class ?? '' }}"
      @if ($needsGeo)
      x-data="{ busy: false, locate(e) {
          if (this.busy || ! navigator.geolocation) return;
          e.preventDefault(); this.busy = true;
          const f = e.target;
          navigator.geolocation.getCurrentPosition(
              (p) => { f.lat.value = p.coords.latitude; f.lng.value = p.coords.longitude; f.accuracy.value = Math.round(p.coords.accuracy); f.submit(); },
              () => f.submit(),
              { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 });
      } }" x-on:submit="locate($event)"
      @endif>
    @csrf
    @if ($needsGeo)
        <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
    @endif
    {{ $slot ?? '' }}
    <button class="{{ $buttonClass ?? 'btn-primary' }}" @if ($needsGeo) x-bind:disabled="busy" @endif><i data-lucide="{{ $icon ?? 'fingerprint' }}" class="size-5"></i>{{ $label }}</button>
    @if ($needsGeo)<p class="mt-2 text-xs text-ink-subtle">{{ __('attendance.policy.location_note') }}</p>@endif
</form>

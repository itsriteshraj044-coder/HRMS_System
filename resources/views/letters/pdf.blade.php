<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ $letter->number }}</title>
<style>
    * { font-family: DejaVu Serif, serif; }
    body { font-size: 12px; color: #0f172a; margin: 0; line-height: 1.6; }
    .head { border-bottom: 1px solid #cbd5e1; padding-bottom: 10px; margin-bottom: 24px; }
    .head td { vertical-align: middle; }
    .company { font-size: 16px; font-weight: bold; }
    .muted { color: #64748b; font-size: 10px; }
    .body { white-space: pre-wrap; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; text-align: center; color: #94a3b8; font-size: 9px; }
</style>
</head>
<body>
<table class="head" width="100%"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" alt="" style="max-height:48px;max-width:180px">@else<span class="company">{{ $tenant->legal_name ?? $tenant->name }}</span>@endif</td>
    <td style="text-align:right" class="muted">{{ $letter->number }}<br>{{ $letter->issued_at?->setTimezone($tenant->timezone)->format('d F Y') }}</td>
</tr></table>
<div class="body">{!! nl2br(e($letter->body)) !!}</div>
<div class="foot">{{ $tenant->branding?->footer_text ?? ($tenant->legal_name ?? $tenant->name) }} · {{ $letter->number }}</div>
</body>
</html>

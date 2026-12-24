<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Labels — {{ $barcode }}</title>
<style>
    @page { margin: 5mm; }
    body { font-family: Arial, sans-serif; margin: 0; }
    .sheet { display: flex; flex-wrap: wrap; gap: 4mm; }
    .label {
        border: 1px dashed #999;
        padding: 2mm;
        box-sizing: border-box;
        page-break-inside: avoid;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        overflow: hidden;
    }
    .label.small { width: 50mm; height: 30mm; }
    .label.medium { width: 100mm; height: 60mm; }
    .label.large { width: 100mm; height: 150mm; }
    .l-name { font-weight: bold; font-size: 11pt; }
    .l-code { font-size: 9pt; color: #333; }
    .l-meta { font-size: 8pt; color: #555; }
    .l-barcode { font-family: 'Courier New', monospace; font-size: 8pt; letter-spacing: 2px; margin-top: 1mm; }
    canvas.bc { max-width: 100%; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
<div class="no-print" style="padding:8px;">
    <button onclick="window.print()" style="padding:6px 14px;">Print</button>
    <button onclick="window.close()" style="padding:6px 14px;">Close</button>
    <span style="margin-left:10px;color:#666;">{{ $quantity }} × {{ $types[$type] ?? $type }} ({{ $sizes[$size] ?? $size }}) — barcode: {{ $barcode }}</span>
</div>

@php
    // Resolve display fields per label type
    $fields = match ($type) {
        'item' => [
            'name' => $subject->name,
            'code' => $subject->sku,
            'meta' => trim(($subject->category->name ?? '').' '.($subject->barcode ? 'BC: '.$subject->barcode : '')),
        ],
        'batch' => [
            'name' => $subject->item->name,
            'code' => $subject->item->sku.' / '.$subject->batch_number,
            'meta' => trim('Batch: '.$subject->batch_number.' '.($subject->expires_at ? 'Exp: '.$subject->expires_at->format('d M Y') : '')),
        ],
        'bin' => [
            'name' => $subject->fullCode(),
            'code' => $subject->name,
            'meta' => trim(($subject->warehouse->name ?? '').' '.($subject->rack->zone->code ?? '')),
        ],
        'rack' => [
            'name' => $subject->code,
            'code' => $subject->name,
            'meta' => trim(($subject->warehouse->name ?? '').' '.($subject->zone->code ?? '')),
        ],
        'location' => [
            'name' => $subject->name,
            'code' => $subject->code,
            'meta' => $subject->type->label() ?? '',
        ],
        default => ['name' => 'Label', 'code' => '', 'meta' => ''],
    };
@endphp

<div class="sheet">
    @for ($i = 0; $i < $quantity; $i++)
        <div class="label {{ $size }}">
            <div class="l-name">{{ $fields['name'] }}</div>
            <div class="l-code">{{ $fields['code'] }}</div>
            @if ($fields['meta'])<div class="l-meta">{{ $fields['meta'] }}</div>@endif
            <canvas class="bc" data-code="{{ $barcode }}" width="300" height="60"></canvas>
            <div class="l-barcode">{{ $barcode }}</div>
        </div>
    @endfor
</div>

<script>
// Minimal Code128-B encoder (subset used by scanners).
function code128(text) {
    const START_B = 104, STOP = 106;
    const patterns = [
        "212222","222122","222221","121223","121322","131222","122213","122312","132212","221213",
        "221312","231212","112232","122132","122231","113222","123122","123221","223211","221132",
        "221231","213212","223112","312131","311222","321122","321221","312212","322112","322211",
        "212123","212321","232121","111323","131123","131321","112313","132113","132311","211313",
        "231113","231311","112133","112331","132131","113123","113321","133121","313121","211331",
        "231131","213113","213311","213131","311123","311321","331121","312113","312311","332111",
        "314111","221411","431111","111224","111422","121124","121421","141122","141221","112214",
        "112412","122114","122411","142112","142211","241211","221114","413111","241112","134111",
        "111242","121142","121241","114212","124112","124211","411212","421112","421211","212141",
        "214121","412121","111143","111341","131141","114113","114311","411113","411311","113141",
        "114131","311141","411131","211412","211214","211232","2331112"
    ];
    // checksum
    let sum = START_B;
    for (let i = 0; i < text.length; i++) {
        const c = text.charCodeAt(i);
        if (c < 32 || c > 126) { console.warn('Non-Code128 char', c); continue; }
        sum += (c - 32) * (i + 1);
    }
    const check = sum % 103;
    const seq = [START_B, ...[...text].map(c => c.charCodeAt(0) - 32), check, STOP];
    return seq.map(i => patterns[i]).join('');
}

document.querySelectorAll('canvas.bc').forEach(function (cv) {
    const code = cv.dataset.code || '';
    const bars = code128(code);
    const ctx = cv.getContext('2d');
    const w = cv.width, h = cv.height;
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = '#000';
    // Pattern digits are alternating bar/space run widths starting with a bar.
    const runs = [];
    bars.split('').forEach((ch, pos) => {
        const width = parseInt(ch, 10);
        runs.push({bar: pos % 2 === 0, width});
    });
    const total = runs.reduce((s, r) => s + r.width, 0);
    const scale = w / total;
    let cx = 0;
    runs.forEach(r => {
        if (r.bar) { ctx.fillRect(cx, 0, r.width * scale, h * 0.85); }
        cx += r.width * scale;
    });
});
</script>
</body>
</html>

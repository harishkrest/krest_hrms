<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Attendance · {{ $point->name }}</title>
    <link href="{{ asset('css/cres.css') }}?v=2" rel="stylesheet">
    <style>
        body { margin: 0; height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; background: var(--cres-navy); color: #fff; font-family: var(--cres-font); text-align: center; }
        .box { background: #fff; padding: 24px; border-radius: 18px; border: 6px solid var(--cres-brass); }
        #qr { width: min(62vh, 80vw); height: min(62vh, 80vw); }
        h1 { margin: 0 0 4px; font-size: clamp(20px, 4vh, 40px); } h2 { margin: 0 0 18px; font-weight: 400; color: #c9d6ea; font-size: clamp(14px, 2.4vh, 24px); }
        .clock { font-size: clamp(22px, 5vh, 52px); font-weight: 700; margin-top: 16px; letter-spacing: 2px; }
        .bar { height: 6px; background: var(--cres-brass-2); margin-top: 12px; border-radius: 3px; transition: width 1s linear; }
        .hint { color: #c9d6ea; margin-top: 10px; } .offline { color: #fca5a5; }
    </style>
</head>
<body>
    <h1>{{ $point->company->name }}</h1>
    <h2>{{ $point->branch->name }} · {{ $point->name }}</h2>
    <div class="box"><div id="qr"></div><div class="bar" id="bar" style="width:100%"></div></div>
    <div class="clock" id="clock">--:--:--</div>
    <div class="hint" id="hint">Open Krest HRMS app → Check In / Check Out → Scan this code</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
    const el = document.getElementById('qr');
    const size = el.clientWidth;
    const qr = new QRCode(el, { width: size, height: size, correctLevel: QRCode.CorrectLevel.M });
    let current = '', rotate = 30, left = 30;

    async function refresh() {
        try {
            const r = await fetch(@json(route('kiosk.code', $token)), { cache: 'no-store' });
            const d = await r.json();
            if (d.code !== current) { current = d.code; qr.makeCode(d.code); }
            rotate = d.rotate_seconds; left = d.expires_in;
            document.getElementById('clock').textContent = d.server_time;
            document.getElementById('hint').className = 'hint';
            document.getElementById('hint').textContent = 'Open Krest HRMS app → Check In / Check Out → Scan this code';
        } catch (e) {
            document.getElementById('hint').className = 'hint offline';
            document.getElementById('hint').textContent = 'Connection lost – retrying…';
        }
        setTimeout(refresh, Math.max(1, Math.min(left, 5)) * 1000);
    }
    setInterval(() => { left = Math.max(0, left - 1); document.getElementById('bar').style.width = (left / rotate * 100) + '%'; }, 1000);
    refresh();
    // keep the screen awake where supported
    if ('wakeLock' in navigator) navigator.wakeLock.request('screen').catch(() => {});
</script>
</body>
</html>

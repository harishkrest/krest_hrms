<?php

/*
|--------------------------------------------------------------------------
| Attendance machine catalogue (Configuration → Attendance Machines)
|--------------------------------------------------------------------------
| Pre-integrated brands and the connectors each supports. Admins only pick a
| brand, connection type and fill IP / port / serial / credentials - no code.
|
| adms_push : the machine pushes punches to HRMS over HTTP ("Cloud / ADMS server"
|             setting on ZKTeco-family firmware: ZKTeco, eSSL, Biomax, Realtime,
|             Identix, Mantra, Secureye ...). Works through NAT; recommended.
| zk_tcp    : HRMS pulls from the machine on the LAN (ZK protocol, UDP 4370).
|             Needs the HRMS server to reach the machine IP (same network / VPN).
| hik_isapi : Hikvision face / access terminals via ISAPI (HTTP digest auth).
| http_json : any machine / middleware that exposes punches as JSON over HTTP
|             (Matrix COSEC, Suprema BioStar, eTimeTrackLite APIs, custom).
| csv_import: upload the export file from the machine software (any brand).
*/

return [
    'connections' => [
        'adms_push' => ['label' => 'ADMS / Cloud push (machine → HRMS)', 'fields' => ['serial_number'], 'pull' => false],
        'zk_tcp' => ['label' => 'ZK protocol pull (LAN, UDP)', 'fields' => ['ip_address', 'port', 'comm_key'], 'pull' => true, 'default_port' => 4370],
        'hik_isapi' => ['label' => 'Hikvision ISAPI (HTTP)', 'fields' => ['ip_address', 'port', 'username', 'password'], 'pull' => true, 'default_port' => 80],
        'http_json' => ['label' => 'HTTP JSON API', 'fields' => ['ip_address', 'username', 'password', 'settings'], 'pull' => true, 'default_port' => 80],
        'csv_import' => ['label' => 'CSV / Excel export upload', 'fields' => ['settings'], 'pull' => false],
    ],

    'brands' => [
        'zkteco' => ['label' => 'ZKTeco', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'essl' => ['label' => 'eSSL', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'biomax' => ['label' => 'Biomax', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'realtime' => ['label' => 'Realtime', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'identix' => ['label' => 'Identix', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'mantra' => ['label' => 'Mantra', 'connections' => ['adms_push', 'csv_import']],
        'secureye' => ['label' => 'Secureye', 'connections' => ['adms_push', 'zk_tcp', 'csv_import']],
        'hikvision' => ['label' => 'Hikvision', 'connections' => ['hik_isapi', 'csv_import']],
        'matrix' => ['label' => 'Matrix COSEC', 'connections' => ['http_json', 'csv_import']],
        'suprema' => ['label' => 'Suprema BioStar', 'connections' => ['http_json', 'csv_import']],
        'other' => ['label' => 'Other / Generic', 'connections' => ['adms_push', 'http_json', 'csv_import']],
    ],

    // ADMS "status" field -> direction (0 check-in, 1 check-out, 4 OT-in, 5 OT-out ...)
    'adms_status_map' => ['0' => 'in', '1' => 'out', '2' => 'out', '3' => 'in', '4' => 'in', '5' => 'out'],
];

{{-- version: 1.0.0 --}}
{{-- ClearlyIP CIP-230v2 initial SIP provisioning template.
     Verified P-codes from exported device XML; test with one device first.
     Initial scope: SIP accounts 1-4, UDP, voicemail/MWI. --}}
@php
    $xmlEscape = static fn ($value) => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $profileCodes = [
        1 => ['server' => 47, 'transport' => 130, 'registration' => 31, 'expires' => 32, 'mwi' => 99],
        2 => ['server' => 747, 'transport' => 830, 'registration' => 731, 'expires' => 732, 'mwi' => 709],
        3 => ['server' => 502, 'transport' => 930, 'registration' => 510, 'expires' => 512, 'mwi' => 515],
        4 => ['server' => 602, 'transport' => 1030, 'registration' => 610, 'expires' => 612, 'mwi' => 615],
    ];
    $accountCodes = [
        1 => ['active'=>271,'profile'=>24082,'label'=>20000,'user'=>35,'auth'=>36,'password'=>34,'display'=>3,'voicemail'=>33],
        2 => ['active'=>401,'profile'=>24083,'label'=>20001,'user'=>735,'auth'=>736,'password'=>734,'display'=>703,'voicemail'=>426],
        3 => ['active'=>501,'profile'=>24084,'label'=>20002,'user'=>504,'auth'=>505,'password'=>506,'display'=>507,'voicemail'=>526],
        4 => ['active'=>601,'profile'=>24085,'label'=>20003,'user'=>604,'auth'=>605,'password'=>606,'display'=>607,'voicemail'=>626],
    ];
    $byNumber = [];
    foreach (($lines ?? []) as $line) {
        $n = (int) ($line['line_number'] ?? 0);
        if ($n >= 1 && $n <= 4) $byNumber[$n] = $line;
    }
@endphp
@switch($flavor)
@case('mac.xml')
<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>
<hl_provision version="1">
  <config version="1">
@foreach ($profileCodes as $n => $codes)
@php
    $line = $byNumber[$n] ?? null;
    $server = trim((string) ($line['server_address_primary'] ?? $line['server_address'] ?? $domain_name ?? ''));
    $port = (string) ($line['sip_port'] ?? '5060');
    // CIP-230v2 ProfileN_Sipserver expects host:port, per exported phone XML.
    if ($server !== '' && !preg_match('/:\d+$/', $server)) $server .= ':' . $port;
    $active = $line && ($line['auth_id'] ?? $line['user_id'] ?? '') !== '';
@endphp
    <P{{ $codes['server'] }} para="Profile{{ $n }}_Sipserver">{{ $xmlEscape($active ? $server : '') }}</P{{ $codes['server'] }}>
    <P{{ $codes['transport'] }} para="Profile{{ $n }}_SipTransport">0</P{{ $codes['transport'] }}>
    <P{{ $codes['registration'] }} para="Profile{{ $n }}_SipRegistration">{{ $active ? 1 : 0 }}</P{{ $codes['registration'] }}>
    <P{{ $codes['expires'] }} para="Profile{{ $n }}_RegisterExpiration">15</P{{ $codes['expires'] }}>
    <P{{ $codes['mwi'] }} para="Profile{{ $n }}_SubscribeForMWI">{{ $active ? 1 : 0 }}</P{{ $codes['mwi'] }}>
@endforeach
@foreach ($accountCodes as $n => $codes)
@php
    $line = $byNumber[$n] ?? null;
    $user = (string) ($line['user_id'] ?? $line['auth_id'] ?? '');
    $auth = (string) ($line['auth_id'] ?? $user);
    $active = $user !== '';
    $label = (string) ($line['display_name'] ?? $user);
@endphp
    <P{{ $codes['active'] }} para="Account{{ $n }}_Active">{{ $active ? 1 : 0 }}</P{{ $codes['active'] }}>
    <P{{ $codes['profile'] }} para="Account{{ $n }}_Profile">{{ $n - 1 }}</P{{ $codes['profile'] }}>
    <P{{ $codes['label'] }} para="Account{{ $n }}_Label">{{ $xmlEscape($label) }}</P{{ $codes['label'] }}>
    <P{{ $codes['user'] }} para="Account{{ $n }}_SipUserId">{{ $xmlEscape($user) }}</P{{ $codes['user'] }}>
    <P{{ $codes['auth'] }} para="Account{{ $n }}_AuthenticateID">{{ $xmlEscape($auth) }}</P{{ $codes['auth'] }}>
    <P{{ $codes['password'] }} para="Account{{ $n }}_AuthenticatePassword">{{ $xmlEscape($line['password'] ?? '') }}</P{{ $codes['password'] }}>
    <P{{ $codes['display'] }} para="Account{{ $n }}_DispalyName">{{ $xmlEscape($label) }}</P{{ $codes['display'] }}>
    <P{{ $codes['voicemail'] }} para="Account{{ $n }}_VoiceMailId">{{ $xmlEscape($settings['voicemail_number'] ?? '*97') }}</P{{ $codes['voicemail'] }}>
@endforeach
  </config>
</hl_provision>
@break
@endswitch

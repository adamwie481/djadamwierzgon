<?php
/**
 * DIAGNOSTYKA - co widzi PHP (cURL) na stronach z intencjami.
 * Niczego nie wysyła na WhatsApp i nic nie zapisuje.
 *
 *   (bez parametrów)     -> sprawdza obie strony (parafia + panel parochialis)
 *   ?raw=1               -> dodatkowo wypisuje surowy HTML (do 30 000 znaków)
 *   ?url=ADRES           -> sprawdza podany adres (tylko trojcaswieta.org.pl i *.parochialis.pl)
 *
 * Wynik skopiuj w całości i wklej do rozmowy.
 */

date_default_timezone_set("Europe/Warsaw");
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: text/plain; charset=utf-8');

// UWAGA: wersja bez klucza - po weryfikacji USUŃ ten plik z serwera.

$urls = [
    "https://trojcaswieta.org.pl/intencje-mszalne/index.html",
    "https://panel.parochialis.pl/parafia/parafia-trojcy-przenajswietszej-rybnik-popielow/intencje",
];

if (!empty($_GET['url'])) {
    $host = parse_url($_GET['url'], PHP_URL_HOST) ?: "";
    $okHost = ($host === "trojcaswieta.org.pl" || $host === "parochialis.pl" || substr($host, -strlen(".parochialis.pl")) === ".parochialis.pl");
    if (!$okHost) {
        exit("Niedozwolony adres (dozwolone: trojcaswieta.org.pl, *.parochialis.pl).\n");
    }
    $urls = [$_GET['url']];
}
$raw = !empty($_GET['raw']);

function get($url)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_ENCODING       => "",
        CURLOPT_USERAGENT      => "Mozilla/5.0 (compatible; IntencjeMonitor/1.0)",
    ]);
    $body = curl_exec($ch);
    $info = [
        "code"  => curl_getinfo($ch, CURLINFO_HTTP_CODE),
        "final" => curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
        "type"  => curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        "err"   => curl_errno($ch) ? curl_error($ch) : null,
    ];
    curl_close($ch);
    return [$body === false ? "" : (string)$body, $info];
}

foreach ($urls as $url) {
    echo str_repeat("=", 70) . "\n";
    echo "ADRES: $url\n";
    [$html, $i] = get($url);

    echo "HTTP: {$i['code']}\n";
    echo "Adres końcowy: {$i['final']}\n";
    echo "Content-Type: {$i['type']}\n";
    echo "Rozmiar: " . strlen($html) . " B\n";
    if ($i['err']) {
        echo "Błąd cURL: {$i['err']}\n";
        continue;
    }

    echo "\n-- Czy surowy HTML zawiera intencje? --\n";
    foreach (["Treść intencji", "Godzina", "Za +", "Za ++", "W intencji", "Nieszpory"] as $needle) {
        echo str_pad($needle, 16) . (stripos($html, $needle) !== false ? "TAK" : "nie") . "\n";
    }

    echo "\n-- Wskazówki, że treść ładuje się skryptem --\n";
    foreach (["<iframe", "fetch(", "XMLHttpRequest", "axios", "__NEXT_DATA__", "application/json", "livewire", "wire:", "hx-get", "data-url"] as $needle) {
        echo str_pad($needle, 16) . (stripos($html, $needle) !== false ? "TAK" : "nie") . "\n";
    }

    echo "\n-- iframe src --\n";
    preg_match_all('~<iframe[^>]+src=["\']([^"\']+)["\']~i', $html, $m);
    echo $m[1] ? implode("\n", array_unique($m[1])) . "\n" : "(brak)\n";

    echo "\n-- script src --\n";
    preg_match_all('~<script[^>]+src=["\']([^"\']+)["\']~i', $html, $m);
    echo $m[1] ? implode("\n", array_slice(array_unique($m[1]), 0, 30)) . "\n" : "(brak)\n";

    echo "\n-- Adresy w kodzie, które wyglądają na API / dane / intencje --\n";
    preg_match_all('~https?://[^"\'\s<>\\\\)]+|["\'](/[A-Za-z0-9_\-./]*(?:api|json|intencj|ajax|feed)[A-Za-z0-9_\-./?=&%]*)["\']~i', $html, $m);
    $found = [];
    foreach ($m[0] as $k => $hit) {
        $v = $m[1][$k] !== "" ? $m[1][$k] : $hit;
        if (preg_match('~parochialis|api|json|intencj|ajax|feed~i', $v)) {
            $found[$v] = true;
        }
    }
    echo $found ? implode("\n", array_slice(array_keys($found), 0, 40)) . "\n" : "(brak)\n";

    echo "\n-- Tekst widoczny dla PHP (pierwsze 1500 znaków, bez skryptów) --\n";
    $t = preg_replace('~<(script|style|noscript)\b.*?</\1>~is', ' ', $html);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
    $t = trim(preg_replace('/\s+/u', ' ', $t));
    echo mb_substr($t, 0, 1500) . "\n";

    if ($raw) {
        echo "\n-- SUROWY HTML (do 30000 znaków) --\n";
        echo mb_substr($html, 0, 30000) . "\n";
    }
    echo "\n";
}

<?php
declare(strict_types=1);

function tcmbTodayRate(string $currencyCode = 'EUR'): ?float
{
    $currencyCode = strtoupper($currencyCode);
    if (!in_array($currencyCode, ['EUR','USD'], true)) {
        return null;
    }

    $context = stream_context_create([
        'http' => ['timeout'=>8,'header'=>"User-Agent: YapıRota/1.0\r\n"],
        'ssl' => ['verify_peer'=>true,'verify_peer_name'=>true]
    ]);
    $xmlData = @file_get_contents('https://www.tcmb.gov.tr/kurlar/today.xml', false, $context);
    if ($xmlData === false) {
        return null;
    }
    $xml = @simplexml_load_string($xmlData);
    if (!$xml) {
        return null;
    }
    foreach ($xml->Currency as $currency) {
        if ((string)$currency['CurrencyCode'] === $currencyCode) {
            $node = $currency->ForexSelling;
            $value = trim((string)$node);
            if ($value !== '') {
                return (float)str_replace(',', '.', $value);
            }
        }
    }
    return null;
}

<?php

declare(strict_types=1);

use AichaDigital\LaraVerifactu\Contracts\InvoiceContract;
use AichaDigital\LaraVerifactu\Services\QrGenerator;
use Carbon\Carbon;

/*
 * AID-2597: ImageMagick formats its drawing coordinates with the C library's
 * LC_NUMERIC. Under a decimal-comma locale (es_ES, de_DE, fr_FR...) the MVG it
 * builds is invalid and the PNG render throws
 * `ImagickException: NonconformingDrawingPrimitiveDefinition`, which rolls back
 * the whole registration. These tests run the PNG path under such a locale.
 */

/**
 * First installed locale whose decimal separator is a comma, or null.
 */
function qrLocaleDecimalCommaLocale(): ?string
{
    $previous = setlocale(LC_NUMERIC, '0');

    try {
        foreach (['es_ES.UTF-8', 'es_ES.utf8', 'de_DE.UTF-8', 'de_DE.utf8', 'fr_FR.UTF-8', 'fr_FR.utf8', 'es_ES', 'de_DE'] as $candidate) {
            if (setlocale(LC_NUMERIC, $candidate) !== false && localeconv()['decimal_point'] === ',') {
                return $candidate;
            }
        }

        return null;
    } finally {
        setlocale(LC_NUMERIC, $previous);
    }
}

/**
 * Run the callback with LC_NUMERIC switched to the given locale, always restoring it.
 */
function qrLocaleRunUnder(string $locale, Closure $callback): mixed
{
    $previous = setlocale(LC_NUMERIC, '0');
    setlocale(LC_NUMERIC, $locale);

    try {
        return $callback();
    } finally {
        setlocale(LC_NUMERIC, $previous);
    }
}

function qrLocaleInvoice(): InvoiceContract
{
    $invoice = Mockery::mock(InvoiceContract::class);
    $invoice->shouldReceive('getIssuerTaxId')->andReturn('B12345678');
    $invoice->shouldReceive('getInvoiceNumber')->andReturn('F-2026-001');
    $invoice->shouldReceive('getIssueDatetime')->andReturn(Carbon::parse('2026-12-12 10:30:00'));
    $invoice->shouldReceive('getTotalAmount')->andReturn(1234.56);

    return $invoice;
}

/**
 * @return array{0: int, 1: int} width and height of the PNG inside a data URI
 */
function qrLocalePngSize(string $dataUri): array
{
    $binary = base64_decode(substr($dataUri, strlen('data:image/png;base64,')), true);
    expect($binary)->toBeString()->toStartWith("\x89PNG");

    $image = new Imagick;
    $image->readImageBlob((string) $binary);

    return [$image->getImageWidth(), $image->getImageHeight()];
}

beforeEach(function () {
    if (! extension_loaded('imagick')) {
        $this->markTestSkipped('AID-2597: Imagick extension not available, the PNG backend cannot run.');
    }

    $locale = qrLocaleDecimalCommaLocale();

    if ($locale === null) {
        $this->markTestSkipped('AID-2597: no decimal-comma locale (es_ES/de_DE/fr_FR) is installed on this machine.');
    }

    $this->decimalCommaLocale = $locale;
    $this->generator = new QrGenerator('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR', 'png');
});

it('renders the PNG QR through generate() under a decimal-comma LC_NUMERIC', function () {
    $qr = qrLocaleRunUnder($this->decimalCommaLocale, fn () => $this->generator->generate(qrLocaleInvoice()));

    expect($qr)->toStartWith('data:image/png;base64,')
        ->and(qrLocalePngSize($qr))->toBe([300, 300]);
});

it('renders the PNG QR through generatePng() under a decimal-comma LC_NUMERIC', function () {
    $qr = qrLocaleRunUnder($this->decimalCommaLocale, fn () => $this->generator->generatePng(qrLocaleInvoice()));

    expect(qrLocalePngSize($qr))->toBe([300, 300]);
});

it('gives back the caller LC_NUMERIC after rendering the PNG', function () {
    $seen = qrLocaleRunUnder($this->decimalCommaLocale, function () {
        $this->generator->generatePng(qrLocaleInvoice());

        return [setlocale(LC_NUMERIC, '0'), localeconv()['decimal_point']];
    });

    expect($seen)->toBe([$this->decimalCommaLocale, ',']);
});

it('gives back the caller LC_NUMERIC when the PNG render throws', function () {
    // A cotejo URL far beyond QR capacity at level M makes the encoder throw
    // inside the scoped render, after LC_NUMERIC was switched to C.
    $invoice = Mockery::mock(InvoiceContract::class);
    $invoice->shouldReceive('getIssuerTaxId')->andReturn('B12345678');
    $invoice->shouldReceive('getInvoiceNumber')->andReturn(str_repeat('F', 4000));
    $invoice->shouldReceive('getIssueDatetime')->andReturn(Carbon::parse('2026-12-12 10:30:00'));
    $invoice->shouldReceive('getTotalAmount')->andReturn(1.0);

    $seen = qrLocaleRunUnder($this->decimalCommaLocale, function () use ($invoice) {
        $thrown = null;

        try {
            $this->generator->generatePng($invoice);
        } catch (Throwable $e) {
            $thrown = $e;
        }

        return [$thrown, setlocale(LC_NUMERIC, '0')];
    });

    expect($seen[0])->toBeInstanceOf(Throwable::class)
        ->and($seen[1])->toBe($this->decimalCommaLocale);
});

it('produces the same PNG bytes under a decimal-comma locale as under C', function () {
    $underC = qrLocaleRunUnder('C', fn () => $this->generator->generatePng(qrLocaleInvoice()));
    $underComma = qrLocaleRunUnder($this->decimalCommaLocale, fn () => $this->generator->generatePng(qrLocaleInvoice()));

    expect($underComma)->toBe($underC);
});

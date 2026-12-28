<?php

namespace Modules\Correspondence\Support;

use BahriCanli\EYazisma\Ag\AkisHttpIstemci;
use BahriCanli\EYazisma\Cades\Cades;
use BahriCanli\EYazisma\Cades\CadesProfilDenetleyici;
use BahriCanli\EYazisma\Cades\CadesProfilYukseltici;
use BahriCanli\EYazisma\Denetim\SertifikaDenetleyici;
use BahriCanli\EYazisma\Enums\ArsivZamanDamgasiSurumu;
use BahriCanli\EYazisma\Enums\CadesProfili;
use BahriCanli\EYazisma\Enums\Surum;
use BahriCanli\EYazisma\Exceptions\EYazismaException;
use BahriCanli\EYazisma\ZamanDamgasi\Rfc3161;
use Modules\Correspondence\Models\SigningSession;

/** Verifies the bridge's attached CMS and finishes its profile on the server. */
class BridgeSignature
{
    public function __construct(
        private CorrespondenceSettings $settings,
        private ?SertifikaDenetleyici $certificates = null,
    ) {
    }

    public function complete(string $signature, string $content, string $step, ?Surum $version): string
    {
        try {
            $signers = Cades::imzacilar($signature, $content);
            $chain = Cades::sertifikalar($signature);
        } catch (EYazismaException $e) {
            throw new PackageException('İmza, oturumun imzalanacak içeriğiyle doğrulanamadı.', previous: $e);
        }

        if ($signers === []) {
            throw new PackageException('İmzacı sertifikası bulunamadı.');
        }

        // Issuer and revocation URLs come from the submitted certificates.
        $checker = $this->certificates ?? SertifikaDenetleyici::dizinden(
            __DIR__.'/../resources/trusted-roots',
            new AkisHttpIstemci(azamiBoyut: 32 * 1024 * 1024, izinliPortlar: [80, 443]),
        );

        foreach ($signers as $signer) {
            try {
                $valid = $checker->denetle($signer, $chain)->gecerli();
            } catch (EYazismaException $e) {
                throw new PackageException('İmzacı sertifikası denetlenemedi.', previous: $e);
            }

            if (! $valid) {
                throw new PackageException('İmzacı sertifikasının zinciri veya iptal durumu doğrulanamadı.');
            }
        }

        $seal = $step === SigningSession::SEAL;
        $longTerm = $seal || $version === Surum::V2;
        $account = $this->settings->timestampService();

        if ($account === null && $longTerm) {
            throw new PackageException('Bu adım için yazışma ayarlarında bir zaman damgası hizmeti tanımlanmalıdır.');
        }

        try {
            if ($account === null) {
                self::requireProfile($signature, CadesProfili::Bes);

                return $signature;
            }

            $host = (string) parse_url($account['url'], PHP_URL_HOST);
            $auth = match (true) {
                str_contains(strtolower($host), 'kamusm') => 'kamusm',
                filled($account['user']) => 'basic',
                default => 'yok',
            };
            $tsa = new Rfc3161($account['url'], $account['user'], $account['password'], $auth, new CertificateHttpClient(followPostRedirects: false));
            $timestamped = CadesProfilYukseltici::tyeYukselt($signature, $tsa);

            if (! $longTerm) {
                self::requireProfile($timestamped, CadesProfili::T, $checker);

                return $timestamped;
            }

            $long = CadesProfilYukseltici::xUzunYukselt($timestamped, $checker);

            return $seal
                ? CadesProfilYukseltici::arsivYukselt($long, $tsa, ArsivZamanDamgasiSurumu::AtsV2, denetleyici: $checker)
                : $long;
        } catch (EYazismaException $e) {
            throw new PackageException('İmza gerekli CAdES profiline yükseltilemedi. Zaman damgası ve sertifika hizmetlerini kontrol edin.', previous: $e);
        }
    }

    private static function requireProfile(string $signature, CadesProfili $target, ?SertifikaDenetleyici $checker = null): void
    {
        foreach (CadesProfilDenetleyici::incele($signature, $checker) as $signer) {
            if ($signer->durum($target) !== 'dogrulandi') {
                throw new EYazismaException("CAdES {$target->value} profili doğrulanamadı.");
            }
        }
    }
}

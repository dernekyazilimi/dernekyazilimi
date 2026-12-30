<?php

namespace Modules\Correspondence\Tests\Support;

use BahriCanli\EYazisma\Cades\CadesImzalayici;
use BahriCanli\EYazisma\Cades\Sertifika;
use BahriCanli\EYazisma\Cades\YerelAnahtarImzalayici;
use BahriCanli\EYazisma\Contracts\HttpIstemci;
use BahriCanli\EYazisma\Denetim\SertifikaDenetleyici;
use BahriCanli\EYazisma\Enums\ImzaAlgoritmasi;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/** Local test CA, CRL and RFC 3161 authority. */
final class BridgeTestPki implements HttpIstemci
{
    public const TSA_URL = 'https://timestamp.example.test/tsa';

    private string $directory;

    public function __construct()
    {
        $this->directory = sys_get_temp_dir().'/bridge-pki-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->directory, 0700);
        $this->write('index', '');
        $this->write('serial', "01\n");
        $this->write('tsa-serial', "01\n");
        $this->write('openssl.cnf', <<<'CNF'
            [req]
            distinguished_name = dn
            [dn]
            [root]
            basicConstraints = critical, CA:true
            keyUsage = critical, keyCertSign, cRLSign
            subjectKeyIdentifier = hash
            [signer]
            basicConstraints = CA:false
            keyUsage = critical, digitalSignature
            crlDistributionPoints = URI:http://pki.example.test/root.crl
            [timestamp]
            basicConstraints = CA:false
            keyUsage = critical, digitalSignature
            extendedKeyUsage = critical, timeStamping
            crlDistributionPoints = URI:http://pki.example.test/root.crl
            [ca]
            default_ca = test_ca
            [test_ca]
            certificate = root.pem
            private_key = root.key
            database = index
            serial = serial
            new_certs_dir = .
            default_md = sha256
            default_days = 7
            default_crl_days = 1
            policy = test_policy
            [test_policy]
            commonName = supplied
            [tsa]
            default_tsa = test_tsa
            [test_tsa]
            serial = tsa-serial
            signer_cert = timestamp.pem
            signer_key = timestamp.key
            signer_digest = sha256
            default_policy = 1.3.6.1.4.1.99999.1
            digests = sha256
            ess_cert_id_alg = sha256
            CNF);
        $this->openssl(['req', '-config', 'openssl.cnf', '-new', '-x509', '-nodes', '-newkey', 'rsa:2048',
            '-subj', '/CN=Bridge Test CA', '-extensions', 'root', '-keyout', 'root.key', '-out', 'root.pem']);
        foreach (['signer', 'timestamp'] as $purpose) {
            $this->openssl(['req', '-config', 'openssl.cnf', '-new', '-nodes', '-newkey', 'rsa:2048',
                '-subj', "/CN=Bridge Test $purpose", '-keyout', "$purpose.key", '-out', "$purpose.csr"]);
            $this->openssl(['ca', '-config', 'openssl.cnf', '-batch', '-notext', '-extensions', $purpose,
                '-in', "$purpose.csr", '-out', "$purpose.pem"]);
        }
    }

    public function __destruct()
    {
        File::deleteDirectory($this->directory);
    }

    public function checker(): SertifikaDenetleyici
    {
        return new SertifikaDenetleyici([file_get_contents("$this->directory/root.pem")], $this);
    }

    public function sign(string $content): string
    {
        return (new CadesImzalayici(
            new YerelAnahtarImzalayici(openssl_pkey_get_private(file_get_contents("$this->directory/signer.key"))),
            Sertifika::pemden(file_get_contents("$this->directory/signer.pem")),
            ImzaAlgoritmasi::RsaSha256,
        ))->imzala($content);
    }

    public function getir(string $adres): string
    {
        if ($adres !== 'http://pki.example.test/root.crl') {
            throw new \LogicException("Unexpected certificate request: $adres");
        }

        // Generate fresh evidence after the stamp, as X Long requires.
        $this->openssl(['ca', '-config', 'openssl.cnf', '-gencrl', '-out', 'root.crl']);

        return $this->openssl(['crl', '-in', 'root.crl', '-outform', 'DER']);
    }

    public function gonder(string $adres, string $govde, array $basliklar = []): string
    {
        if ($adres !== self::TSA_URL) {
            throw new \LogicException("Unexpected timestamp request: $adres");
        }

        $this->write('request.tsq', $govde);

        return $this->openssl(['ts', '-reply', '-config', 'openssl.cnf', '-queryfile', 'request.tsq']);
    }

    private function write(string $name, string $contents): void
    {
        file_put_contents("$this->directory/$name", $contents);
    }

    private function openssl(array $arguments): string
    {
        return (new Process(['openssl', ...$arguments], $this->directory))->mustRun()->getOutput();
    }
}

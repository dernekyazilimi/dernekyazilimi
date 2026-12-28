<?php

namespace Modules\Correspondence\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ProcessLogs;
use App\Support\Organization;
use BahriCanli\EYazisma\Paket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Correspondence\Models\Letter;
use Modules\Correspondence\Models\SigningSession;
use Modules\Correspondence\Support\BridgeSignature;
use Modules\Correspondence\Support\LetterPackage;
use Modules\Correspondence\Support\PackageException;
use Modules\Correspondence\Support\PdfSigningDocument;
use Modules\Correspondence\Support\SignedLetterPdf;

/**
 * What the signing application on the signer's computer talks to. The link
 * is the only credential: single-use, short-lived and bound to one step of
 * one letter.
 */
class SigningController extends Controller
{
    /**
     * The bytes the bridge signs with the card.
     */
    public function show(string $token, LetterPackage $packages, Organization $organization): JsonResponse
    {
        [$session, $package] = $this->session($token, $packages);
        $input = $this->signingInput($session, $session->letter, $package);
        $pdf = $session->step === SigningSession::PDF;

        return response()->json([
            'organization' => $organization->name(),
            'document_no' => $session->letter->document_no,
            'subject' => $session->letter->subject,
            'step' => $session->step,
            'step_label' => SigningSession::STEPS[$session->step],
            'filename' => match ($session->step) {
                SigningSession::PDF => 'YaziPdfImzaVerisi.bin',
                SigningSession::SEAL => 'NihaiOzet.xml',
                SigningSession::SIGNATURE => 'PaketOzeti.xml',
            },
            'content' => base64_encode($pdf ? PdfSigningDocument::bytes($input) : $input),
            'profile' => 'BES',
            'expires_at' => $session->expires_at->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Verifies the bridge signature before spending its single-use link.
     */
    public function store(Request $request, string $token, LetterPackage $packages, BridgeSignature $profiles): JsonResponse
    {
        [$session, $package] = $this->session($token, $packages);

        $data = $request->validate(['signature' => ['required', 'string', 'max:60000000']]);
        $signature = base64_decode($data['signature'], true);

        if ($signature === false || $signature === '') {
            return response()->json(['message' => 'İmza base64 olarak gönderilmelidir.'], 422);
        }

        $input = $this->signingInput($session, $session->letter, $package);
        $pdf = $session->step === SigningSession::PDF;

        try {
            // TSA and revocation requests can take time. Recheck the session
            // and the exact input under a lock before saving their result.
            $signature = $profiles->complete(
                $signature,
                $pdf ? PdfSigningDocument::bytes($input) : $input,
                $session->step,
                $package?->surum(),
            );
            if ($pdf) {
                $signature = PdfSigningDocument::complete($input, $signature);
                app(SignedLetterPdf::class)->validate($signature, $input, true);
            }

            return DB::transaction(function () use ($session, $package, $packages, $input, $pdf, $signature) {
                $locked = SigningSession::whereKey($session->id)->lockForUpdate()->first();
                $letter = Letter::whereKey($session->letter_id)->lockForUpdate()->firstOrFail();
                $conflict = response()->json(['message' => 'İmza bağlantısı veya imzalanacak belge artık güncel değil.'], 409);
                abort_unless($locked && ! $locked->used_at && $locked->expires_at->isFuture() && $letter->isNumbered(), $conflict);
                $current = $pdf ? null : $packages->open($letter);
                abort_unless($pdf
                    ? ! $letter->hasSignedPdf() && ! $letter->package_path
                    : $current !== null && $current->surum() === $package->surum() && LetterPackage::pendingStep($current) === $locked->step,
                    $conflict);
                abort_unless($this->signingInput($locked, $letter, $current) === $input, $conflict);

                if ($pdf) {
                    if (! Storage::disk('local')->put($letter->signedPdfPath(), $signature)) {
                        throw new PackageException('İmzalı PDF kaydedilemedi.');
                    }
                    $message = 'PDF imzalandı. EYP oluşturabilirsiniz.';
                    $complete = false;
                    $log = 'PDF imzalandı';
                } else {
                    $finished = $locked->step === SigningSession::SEAL
                        ? $packages->seal($letter, $signature)
                        : $packages->sign($letter, $signature);
                    $message = SigningSession::STEPS[$locked->step].' pakete eklendi.';
                    $complete = LetterPackage::isComplete($finished);
                    $log = mb_strtolower(SigningSession::STEPS[$locked->step]).' eklendi';
                }

                $locked->forceFill(['used_at' => now()])->save();
                (new ProcessLogs)->forceFill([
                    'process_by' => $locked->created_by,
                    'process_type' => 'change',
                    'process' => "İmza uygulamasından {$log} ({$letter->document_no})",
                    'request_ip' => $this->getClientIp(),
                ])->save();

                return response()->json(['message' => $message, 'complete' => $complete]);
            });
        } catch (PackageException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function signingInput(SigningSession $session, Letter $letter, ?Paket $package): string
    {
        if ($session->step === SigningSession::PDF) {
            $pdf = Storage::disk('local')->get($letter->directory().'/signing.pdf');
            abort_if($pdf === null, response()->json(['message' => 'İmzalanacak PDF bulunamadı.'], 404));

            return $pdf;
        }

        return $session->step === SigningSession::SEAL ? $package->nihaiOzet() : $package->paketOzeti();
    }

    /**
     * @return array{0: SigningSession, 1: ?Paket}
     */
    private function session(string $token, LetterPackage $packages): array
    {
        $session = SigningSession::findUsable($token);
        if ($session?->step === SigningSession::PDF) {
            abort_unless($session->letter->isNumbered() && ! $session->letter->hasSignedPdf() && ! $session->letter->package_path, response()->json(['message' => 'PDF imza bağlantısı artık kullanılamaz.'], 404));

            return [$session, null];
        }
        $package = $session?->letter->isNumbered() ? $packages->open($session->letter) : null;

        // The link is for the step the package was waiting for when it was made.
        $expected = $package ? LetterPackage::pendingStep($package) : null;

        abort_if($session === null || $expected !== $session->step, response()->json(['message' => 'İmza bağlantısı geçersiz ya da süresi dolmuş.'], 404));

        return [$session, $package];
    }
}

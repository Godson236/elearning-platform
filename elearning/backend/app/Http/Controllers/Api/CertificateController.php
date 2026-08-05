<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function myCertificates(Request $request)
    {
        $certs = Certificate::with('course:id,title')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($certs);
    }

    /** Génère (si nécessaire) puis renvoie le PDF du certificat pour un cours terminé. */
    public function download(Request $request, Course $course)
    {
        $user = $request->user();

        $certificate = Certificate::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        abort_unless($certificate, 404, 'Aucun certificat trouvé — le cours n\'est pas encore terminé à 100%.');

        if (! $certificate->pdf_path || ! Storage::disk('public')->exists($certificate->pdf_path)) {
            $pdf = Pdf::loadView('certificates.template', [
                'user' => $user,
                'course' => $course,
                'certificate' => $certificate,
            ])->setPaper('a4', 'landscape');

            $path = "certificates/{$certificate->certificate_number}.pdf";
            Storage::disk('public')->put($path, $pdf->output());
            $certificate->update(['pdf_path' => $path]);
        }

        return response()->json([
            'certificate' => $certificate,
            'download_url' => asset('storage/'.$certificate->pdf_path),
        ]);
    }
}

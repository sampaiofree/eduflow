<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\School;
use App\Services\CourseFiles;
use App\Services\MediaUnavailable;
use App\Services\SchoolStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class PublicAssetController extends Controller
{
    private const array RESPONSE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'Vary' => 'Accept',
    ];

    public function __construct(private SchoolStorage $storage, private CourseFiles $files) {}

    public function publicFile(Request $request, string $school, string $course, string $kind, string $id): Response
    {
        $schoolModel = School::where('slug', $school)->where('status', 'active')->firstOrFail();
        $record = $schoolModel->courses()->where('slug', $course)->publiclyVisible()->firstOrFail();

        return $this->fileResponse($request, $record, $kind, (int) $id, false);
    }

    public function previewSchoolLogo(Request $request, School $school): Response
    {
        abort_unless($request->user()?->can('update', $school), 404);

        return $this->deliver($request, $school->id, $school->logo_path, $this->files->prefix($school));
    }

    public function previewFile(Request $request, Course $course, string $kind, string $id): Response
    {
        abort_unless($request->user()?->can('update', $course), 404);

        return $this->fileResponse($request, $course, $kind, (int) $id, true);
    }

    private function fileResponse(Request $request, Course $course, string $kind, int $id, bool $preview): Response
    {
        $path = null;
        $name = 'imagem';
        if ($kind === 'logo') {
            $path = $course->school->logo_path;
        }
        if ($kind === 'cover') {
            $path = $course->cover_path;
        }
        if ($kind === 'pdf') {
            $query = $course->contents()->whereKey($id)->where('type', 'pdf')->where('is_free', true);
            if (! $preview) {
                $query->where('status', 'published');
            }
            $item = $query->firstOrFail();
            $path = $item->pdf_path;
            $name = (Str::slug($item->title) ?: 'apostila').'.pdf';
        }
        if ($kind === 'certificate') {
            $query = $course->certificates()->whereKey($id);
            if (! $preview) {
                $query->where('status', 'published')->whereHas('plans', fn ($q) => $q->where('status', 'active')->where('plans.course_id', $course->id));
            }
            $position = filter_var($request->query('imagem', '1'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => Certificate::MAX_MODEL_IMAGES],
            ]);
            abort_if($position === false, 404);
            $path = $query->firstOrFail()->modelImages()[$position - 1]['path'] ?? null;
        }
        $prefix = $kind === 'logo' ? $this->files->prefix($course->school) : $this->files->prefix($course);

        return $this->deliver($request, $course->school_id, $path, $prefix, $kind === 'pdf' ? $name : null);
    }

    private function deliver(Request $request, int $schoolId, ?string $path, string $prefix, ?string $pdfName = null): Response
    {
        abort_unless($this->storage->authorizedPath($path, $prefix), 404, '', self::RESPONSE_HEADERS);
        $settings = $this->storage->settings($schoolId);
        abort_unless($settings, 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);
        $ttl = (int) config('eduflow.signed_url_seconds');

        try {
            $disk = $this->storage->disk($settings);
            abort_unless($this->storage->perform(fn () => $disk->fileExists($path)), 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);

            $options = ['ResponseCacheControl' => 'private, no-store'];
            if ($pdfName) {
                $options['ResponseContentType'] = 'application/pdf';
                $options['ResponseContentDisposition'] = (new ResponseHeaderBag)->makeDisposition(
                    ResponseHeaderBag::DISPOSITION_INLINE,
                    $pdfName,
                );
            }
            $url = $this->storage->perform(fn () => $disk->temporaryUrl($path, now()->addSeconds($ttl), $options));
        } catch (MediaUnavailable) {
            Log::notice('Falha ao acessar mídia R2', ['school_id' => $schoolId]);
            abort(503, 'Arquivo temporariamente indisponível.', self::RESPONSE_HEADERS);
        }

        if ($pdfName && $request->wantsJson()) {
            return response()->json(['url' => $url, 'expiresIn' => $ttl, 'filename' => $pdfName], headers: self::RESPONSE_HEADERS);
        }

        return redirect()->away($url, 302, self::RESPONSE_HEADERS);
    }
}

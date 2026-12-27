<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\School;
use App\Models\SchoolStorageSetting;
use App\Services\CourseAccess;
use App\Services\CourseFiles;
use App\Services\CoverVariants;
use App\Services\LicensedMaterialMedia;
use App\Services\LicensingOfferWriter;
use App\Services\MaterialPages;
use App\Services\MediaUnavailable;
use App\Services\PartnerCatalog;
use App\Services\SchoolStorage;
use Aws\S3\Exception\S3Exception;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
        $schoolModel = School::where('slug', $school)->where('status', 'active')->first();
        $record = $schoolModel?->courses()->where('slug', $course)->publiclyVisible()->first();
        abort_unless($record, 404, '', self::RESPONSE_HEADERS);

        return $this->fileResponse($request, $record->setRelation('school', $schoolModel), $kind, (int) $id, false);
    }

    public function globalCreditCover(Request $request, PartnerCatalog $catalog, int $offer): Response
    {
        $offer = $catalog->catalog()->findOrFail($offer);

        return $this->deliver($request, $offer->producer_school_id, $offer->commercial_template['cover'] ?? null, $this->files->prefix($offer->sourceCourse));
    }

    public function partnerCover(Request $request, PartnerCatalog $catalog, int $offer): Response
    {
        $offer = $catalog->visibleOffer($offer);

        return $this->deliver($request, $offer->producer_school_id, $offer->commercial_template['cover'] ?? null, $this->files->prefix($offer->sourceCourse));
    }

    public function licensingCover(Request $request, string $publicKey): Response
    {
        $offer = LicensingOffer::where('public_key', $publicKey)->with(['producer', 'sourceCourse'])->firstOrFail();
        $offer = app(LicensingOfferWriter::class)->publicOffer($offer->producer->slug, $offer->sourceCourse->slug);
        $course = $offer->sourceCourse;

        return $this->deliver($request, $course->school_id, $offer->cover_path ?? $course->cover_path, $this->files->prefix($course));
    }

    public function previewLicensingCover(Request $request, string $publicKey): Response
    {
        $offer = LicensingOffer::where('public_key', $publicKey)->with('sourceCourse')->firstOrFail();
        Gate::authorize('view', $offer);
        $course = $offer->sourceCourse;

        return $this->deliver($request, $course->school_id, $offer->cover_path ?? $course->cover_path, $this->files->prefix($course));
    }

    public function studentSchoolLogo(Request $request, School $studentSchool): Response
    {
        abort_unless($studentSchool->logo_path, 404, '', self::RESPONSE_HEADERS);
        $settings = $this->storage->brand($studentSchool->id);
        abort_unless($settings, 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);

        return $this->deliver(
            $request, $studentSchool->id, $studentSchool->logo_path, $this->files->prefix($studentSchool),
            version: $this->files->publicImageVersion($studentSchool->logo_path, $settings), settings: $settings,
        );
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

    public function memberCertificateModel(Request $request, School $studentSchool, string $course, int $certificate): Response
    {
        $access = app(CourseAccess::class);
        $lead = $access->member($request, $studentSchool) ?? abort(404);
        $record = $access->memberCourse($studentSchool, $course);
        $plans = $access->memberPlans($lead, $record);
        $cert = $record->certificates()->where('school_id', $studentSchool->id)->where('status', 'published')->findOrFail($certificate);
        abort_unless($plans !== [] && (in_array($cert->id, $access->memberCertificateIds($record, $plans), true)
            || $cert->plans()->where('status', 'active')->exists()
            || $cert->issuedCertificates()->issued()->where('school_id', $studentSchool->id)->where('lead_id', $lead->id)->exists()), 404);

        return $this->fileResponse($request, $record, 'certificate', $certificate, true);
    }

    public function publicMaterialPage(Request $request, string $school, string $course, string $content, string $page): Response
    {
        $record = app(CourseAccess::class)->resolve($school, $course);

        return $this->materialPage($request, $record, (int) $content, (int) $page, false);
    }

    public function memberMaterialPage(Request $request, School $studentSchool, string $course, string $content, string $page): Response
    {
        $access = app(CourseAccess::class);
        $lead = $access->member($request, $studentSchool);
        abort_unless($lead, 404, '', self::RESPONSE_HEADERS);
        $record = $access->memberCourse($studentSchool, $course);
        $plans = $access->memberPlans($lead, $record);
        abort_if($plans === [], 404, '', self::RESPONSE_HEADERS);

        return $this->materialPage($request, $record, (int) $content, (int) $page, false, $access->memberContentIds($record, $plans));
    }

    public function partnerMaterialPage(Request $request, PartnerCatalog $catalog, int $offer, int $content, int $page): Response
    {
        $material = $catalog->previewContent($offer, $content);
        abort_unless($material->type === 'pdf' && $material->material_format === 'images'
            && $request->query('v') === (string) $material->file_version, 404, '', self::RESPONSE_HEADERS);

        return $this->pageResponse($request, $material->course, $material, $page, false);
    }

    public function previewMaterialPage(Request $request, Course $course, string $content, string $page): Response
    {
        abort_unless($request->user()?->can('update', $course), 404);

        return $this->materialPage($request, $course, (int) $content, (int) $page, true);
    }

    public function previewStagedPage(Request $request, Course $course, MaterialPages $pages): Response
    {
        abort_unless($request->user()?->can('update', $course), 404);
        $token = $request->query('token');
        abort_unless(is_string($token) && strlen($token) <= 4000, 404, '', self::RESPONSE_HEADERS);

        return $this->webp($request, $course, $pages->previewPath($course, $token));
    }

    private function materialPage(Request $request, Course $course, int $content, int $page, bool $preview, ?array $paidContentIds = null): Response
    {
        $material = $this->material($request, $course, $content, 'images', $preview, $paidContentIds);

        return $this->pageResponse($request, $course, $material, $page, $preview);
    }

    private function pageResponse(Request $request, Course $course, Content $material, int $page, bool $preview): Response
    {
        $record = $material->pages()->whereKey($page)->where('school_id', $course->school_id)->first();
        $size = $request->query('tamanho');
        if ($size === 'leitura' && $record?->reading_path !== null) {
            try {
                return $this->webp($request, $course, $record->reading_path);
            } catch (NotFoundHttpException) {
                return $this->webp($request, $course, $record->image_path);
            }
        }

        $path = $preview && $size === 'miniatura' ? $record?->thumbnail_path : $record?->image_path;

        return $this->webp($request, $course, $path);
    }

    private function material(Request $request, Course $course, int $id, string $format, bool $preview, ?array $paidContentIds = null): Content
    {
        $query = $course->contents()->whereKey($id)->where('school_id', $course->school_id)
            ->where('type', 'pdf')->where('material_format', $format);
        if (! $preview) {
            $query->where('status', 'published');
        }
        $item = $query->first();
        $version = $request->query('v');
        abort_unless($item && is_string($version) && $version === (string) $item->file_version, 404, '', self::RESPONSE_HEADERS);
        $access = app(CourseAccess::class);
        abort_unless($preview || $access->material($item, $course, $paidContentIds !== null || $access->leadId($request, $course) !== null, $paidContentIds ?? []), 404, '', self::RESPONSE_HEADERS);

        return $item;
    }

    private function webp(Request $request, Course $course, ?string $path): Response
    {
        abort_unless($this->storage->authorizedPath($path, $this->files->prefix($course)), 404, '', self::RESPONSE_HEADERS);
        $settings = app(LicensedMaterialMedia::class)->shared($path) ? $this->storage->brand($course->school_id) : $this->storage->settings($course->school_id);
        abort_unless($settings, 404, '', self::RESPONSE_HEADERS);
        $headers = self::RESPONSE_HEADERS + ['Content-Type' => 'image/webp'];

        try {
            if (app(LicensedMaterialMedia::class)->protectedPath($path)) {
                $bytes = app(LicensedMaterialMedia::class)->read($course, $path, $settings);

                return response($request->isMethod('HEAD') ? '' : $bytes, 200, $headers + ['Cache-Control' => 'private, no-store']);
            }
            $disk = $this->storage->disk($settings);
            if ($request->isMethod('HEAD')) {
                abort_unless($this->storage->perform(fn () => $disk->fileExists($path)), 404, '', self::RESPONSE_HEADERS);

                return response('', 200, $headers);
            }
            try {
                $stream = $this->storage->perform(fn () => $disk->readStream($path));
            } catch (MediaUnavailable $exception) {
                abort_unless($this->storage->perform(fn () => $disk->fileExists($path)), 404, '', self::RESPONSE_HEADERS);
                throw $exception;
            }
            abort_unless(is_resource($stream), 404, '', self::RESPONSE_HEADERS);

            return response()->stream(function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            }, 200, $headers);
        } catch (MediaUnavailable) {
            Log::notice('Falha ao acessar página de apostila no R2', ['school_id' => $course->school_id]);
            abort(503, 'Arquivo temporariamente indisponível.', self::RESPONSE_HEADERS);
        }
    }

    private function fileResponse(Request $request, Course $course, string $kind, int $id, bool $preview): Response
    {
        $path = null;
        $name = 'imagem';
        $settings = null;
        if ($kind === 'logo') {
            $path = $course->school->logo_path;
        }
        if ($kind === 'cover') {
            $path = $course->cover_path;
            if ($request->query('largura') !== null) {
                $width = filter_var($request->query('largura'), FILTER_VALIDATE_INT);
                $settings = $this->storage->brand($course->school_id);
                $path = $width !== false && $settings ? (app(CoverVariants::class)->paths($course, $settings)[$width] ?? null) : null;
            }
        }
        if ($kind === 'pdf') {
            abort_if($request->query->has('download'), 404, '', self::RESPONSE_HEADERS);
            $item = $this->material($request, $course, $id, 'pdf', $preview);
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
            abort_if($position === false, 404, '', self::RESPONSE_HEADERS);
            $image = $query->first()?->modelImages()[$position - 1] ?? [];
            $path = $request->query('tamanho') === 'miniatura' ? ($image['thumbnail'] ?? null) : ($image['path'] ?? null);
        }
        if ($kind === 'testimonial') {
            $testimonial = $course->presentation_testimonials[$id] ?? [];
            abort_unless($preview || ($testimonial['authorized'] ?? false), 404, '', self::RESPONSE_HEADERS);
            $path = $testimonial['photo'] ?? null;
        }
        $prefix = $kind === 'logo' ? $this->files->prefix($course->school) : $this->files->prefix($course);
        $version = ! $preview && $kind !== 'pdf' ? $request->query('v') : null;

        return $this->deliver($request, $course->school_id, $path, $prefix, $kind === 'pdf' ? $name : null, $version, $settings);
    }

    private function deliver(Request $request, int $schoolId, ?string $path, string $prefix, ?string $pdfName = null, mixed $version = null, ?SchoolStorageSetting $settings = null): Response
    {
        abort_unless($this->storage->authorizedPath($path, $prefix), 404, '', self::RESPONSE_HEADERS);
        $settings ??= $pdfName === null ? $this->storage->brand($schoolId) : $this->storage->settings($schoolId);
        abort_unless($settings, 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);
        $headers = self::RESPONSE_HEADERS;
        if ($pdfName !== null) {
            return $this->pdf($request, $settings, $path, $pdfName);
        }
        $options = ['ResponseCacheControl' => $headers['Cache-Control']];
        $ttl = (int) config('eduflow.signed_url_seconds');
        $expiresAt = now()->utc()->addSeconds($ttl);

        try {
            if ($version !== null) {
                abort_unless(is_string($version), 404, '', self::RESPONSE_HEADERS);

                return $this->image($request, $settings, $path, $version);
            }
            $disk = $this->storage->disk($settings);
            abort_unless($this->storage->perform(fn () => $disk->fileExists($path)), 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);

            $url = $this->storage->perform(fn () => $disk->temporaryUrl($path, $expiresAt, $options));
        } catch (MediaUnavailable) {
            Log::notice('Falha ao acessar mídia R2', ['school_id' => $schoolId]);
            abort(503, 'Arquivo temporariamente indisponível.', self::RESPONSE_HEADERS);
        }

        return redirect()->away($url, 302, $headers);
    }

    private function image(Request $request, SchoolStorageSetting $settings, string $path, string $version): Response
    {
        abort_unless(hash_equals($this->files->publicImageVersion($path, $settings), $version), 404, '', self::RESPONSE_HEADERS);
        $headers = self::RESPONSE_HEADERS;
        unset($headers['Vary']);
        $headers['Cache-Control'] = 'private, no-cache, max-age=0, must-revalidate';
        $response = response('', 200, $headers)->setEtag($version);
        $limit = (int) config('eduflow.image_max_kb') * 1024;

        if ($request->headers->has('If-None-Match') || $request->isMethod('HEAD')) {
            $metadata = $this->storage->metadata($settings, $path);
            abort_unless($metadata && $metadata['size'] <= $limit && in_array($metadata['mime'], CourseFiles::IMAGE_MIMES, true), 404, '', self::RESPONSE_HEADERS);
            $response->headers->set('Content-Type', $metadata['mime']);
            $response->headers->set('Content-Length', (string) $metadata['size']);
            if ($response->isNotModified($request) || $request->isMethod('HEAD')) {
                return $response;
            }
        }

        $disk = $this->storage->disk($settings);
        try {
            $stream = $this->storage->perform(fn () => $disk->readStream($path));
        } catch (MediaUnavailable $exception) {
            abort_unless($this->storage->perform(fn () => $disk->fileExists($path)), 404, '', self::RESPONSE_HEADERS);
            throw $exception;
        }
        abort_unless(is_resource($stream), 404, '', self::RESPONSE_HEADERS);
        try {
            $bytes = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }
        abort_unless(is_string($bytes) && strlen($bytes) <= $limit, 404, '', self::RESPONSE_HEADERS);
        $mime = @getimagesizefromstring($bytes)['mime'] ?? null;
        abort_unless(in_array($mime, CourseFiles::IMAGE_MIMES, true), 404, '', self::RESPONSE_HEADERS);
        $response->headers->set('Content-Type', $mime);
        $response->headers->set('Content-Length', (string) strlen($bytes));

        return $response->setContent($bytes);
    }

    private function pdf(Request $request, SchoolStorageSetting $settings, string $path, string $filename): Response
    {
        $headers = self::RESPONSE_HEADERS + [
            'Content-Type' => 'application/pdf',
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => (new ResponseHeaderBag)->makeDisposition(
                ResponseHeaderBag::DISPOSITION_INLINE,
                $filename,
            ),
        ];
        try {
            $metadata = $this->storage->metadata($settings, $path);
            abort_unless($metadata, 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);
            if ($request->wantsJson() && ! $request->headers->has('Range')) {
                return response()->json(['url' => $request->url().'?v='.$request->query('v'), 'expiresIn' => (int) config('eduflow.signed_url_seconds'), 'filename' => $filename], headers: self::RESPONSE_HEADERS);
            }

            $size = $metadata['size'];
            $start = 0;
            $end = $size - 1;
            $range = $request->header('Range');
            if ($range !== null) {
                $invalidHeaders = ['Content-Range' => 'bytes */'.$size] + self::RESPONSE_HEADERS;
                abort_unless(preg_match('/\Abytes=(\d*)-(\d*)\z/', $range, $matches) && ($matches[1] !== '' || $matches[2] !== ''), 416, '', $invalidHeaders);
                if ($matches[1] === '') {
                    $start = max(0, $size - (int) $matches[2]);
                } else {
                    $start = (int) $matches[1];
                    $end = $matches[2] === '' ? $end : min($end, (int) $matches[2]);
                }
                abort_if($start > $end, 416, '', $invalidHeaders);
                $headers['Content-Range'] = "bytes $start-$end/$size";
            }
            $length = $end - $start + 1;
            $headers['Content-Length'] = (string) $length;
            $status = $range === null ? 200 : 206;
            if ($request->isMethod('HEAD')) {
                return response('', $status, $headers);
            }

            $disk = $this->storage->disk($settings);
            if ($disk instanceof AwsS3V3Adapter) {
                $options = ['Bucket' => $settings->bucket, 'Key' => $path, '@http' => ['stream' => true]];
                if ($range !== null) {
                    $options['Range'] = "bytes=$start-$end";
                }
                $body = $disk->getClient()->getObject($options)['Body'];

                return response()->stream(function () use ($body): void {
                    try {
                        while (! $body->eof()) {
                            echo $body->read(65536);
                        }
                    } finally {
                        $body->close();
                    }
                }, $status, $headers);
            } else {
                $stream = $this->storage->perform(fn () => $disk->readStream($path));
                if (is_resource($stream) && $start > 0) {
                    fseek($stream, $start);
                }
            }
            abort_unless(is_resource($stream), 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);

            return response()->stream(function () use ($stream, $length): void {
                try {
                    stream_copy_to_stream($stream, fopen('php://output', 'wb'), $length);
                } finally {
                    fclose($stream);
                }
            }, $status, $headers);
        } catch (S3Exception $exception) {
            abort_if($exception->getStatusCode() === 404, 404, 'Arquivo indisponível.', self::RESPONSE_HEADERS);
            abort(503, 'Arquivo temporariamente indisponível.', self::RESPONSE_HEADERS);
        } catch (MediaUnavailable) {
            abort(503, 'Arquivo temporariamente indisponível.', self::RESPONSE_HEADERS);
        }
    }
}

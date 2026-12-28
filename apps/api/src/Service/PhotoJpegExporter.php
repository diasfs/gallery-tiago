<?php

namespace App\Service;

use App\Entity\Face;
use App\Entity\Photo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Process\Process;

/**
 * On-demand JPEG export from the gallery master (AVIF) or original fallback.
 */
final class PhotoJpegExporter
{
    /** Crop side as a multiple of the larger face bbox side (head + shoulders). */
    private const FACE_CROP_PADDING = 2.5;

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly string $vipsBinary = 'vips',
        private readonly int $jpegQuality = 85,
    ) {
    }

    /** @return string absolute path to a temp JPEG file (caller deletes) */
    public function export(Photo $photo): string
    {
        $relative = $photo->getAvifPath() ?? $photo->getOriginalPath();
        if (null === $relative || '' === $relative) {
            throw new NotFoundHttpException('Photo has no downloadable image.');
        }

        $source = $this->sourcePath($relative);
        $destination = $this->tempFile('.jpg');
        $this->run(['copy', $source, \sprintf('%s[Q=%d]', $destination, $this->jpegQuality)], $destination);

        return $destination;
    }

    /**
     * Square JPEG around the face, padded and resized to $size px — the stored
     * crops are tight bbox cuts, often too small for link previews.
     *
     * @return string absolute path to a temp JPEG file (caller deletes)
     */
    public function exportFaceCrop(Face $face, int $size = 600): string
    {
        if (!$face->isShareable()) {
            throw new NotFoundHttpException('Face has no shareable image.');
        }

        $source = $this->sourcePath((string) $face->getPhoto()?->getAvifPath());
        $dimensions = getimagesize($source);
        if (false === $dimensions) {
            throw new NotFoundHttpException('Photo file is not readable.');
        }
        [$imageWidth, $imageHeight] = $dimensions;

        $x = (float) $face->getX();
        $y = (float) $face->getY();
        $width = (float) $face->getWidth();
        $height = (float) $face->getHeight();
        $side = (int) min(max($width, $height) * self::FACE_CROP_PADDING, $imageWidth, $imageHeight);
        $left = (int) max(0, min($imageWidth - $side, $x + $width / 2 - $side / 2));
        $top = (int) max(0, min($imageHeight - $side, $y + $height / 2 - $side / 2));

        $area = $this->tempFile('.v');
        $destination = $this->tempFile('.jpg');
        try {
            $this->run(['crop', $source, $area, (string) $left, (string) $top, (string) $side, (string) $side], $destination);
            $this->run(['thumbnail', $area, \sprintf('%s[Q=%d,strip]', $destination, $this->jpegQuality), (string) $size], $destination);
        } finally {
            @unlink($area);
        }

        return $destination;
    }

    public function suggestFilename(Photo $photo): string
    {
        $title = $photo->getTitle();
        if (null !== $title && '' !== trim($title)) {
            $slug = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $title) ?? 'photo';
            $slug = trim($slug, '-');
            if ('' !== $slug) {
                return $slug.'.jpg';
            }
        }

        return (string) $photo->getId().'.jpg';
    }

    private function sourcePath(string $relative): string
    {
        $source = $this->storage->absolutePath($relative);
        if (!is_file($source)) {
            throw new NotFoundHttpException('Photo file not found.');
        }

        return $source;
    }

    private function tempFile(string $extension): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'gallery-jpeg-');
        if (false === $tmp) {
            throw new \RuntimeException('Could not create temp file for JPEG export.');
        }
        $path = $tmp.$extension;
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Could not create temp file for JPEG export.');
        }

        return $path;
    }

    /** @param list<string> $arguments */
    private function run(array $arguments, string $destination): void
    {
        $process = new Process([$this->vipsBinary, ...$arguments]);
        $process->setTimeout(120);
        $process->run();

        if (!$process->isSuccessful()) {
            @unlink($destination);
            throw new \RuntimeException('JPEG export failed: '.$process->getErrorOutput());
        }
    }
}

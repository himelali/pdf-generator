<?php

namespace Himelali\PdfGenerator\Tests\Unit\Output;

use Himelali\PdfGenerator\Exceptions\PdfGenerationException;
use Himelali\PdfGenerator\Output\PdfWriter;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

class PdfWriterTest extends TestCase
{
    public function test_it_writes_to_a_local_path_creating_directories(): void
    {
        $filesystem = $this->createStub(Factory::class);
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf-writer-' . uniqid();
        $path = $dir . DIRECTORY_SEPARATOR . 'nested' . DIRECTORY_SEPARATOR . 'file.pdf';

        (new PdfWriter($filesystem))->write('%PDF-data', $path);

        $this->assertStringEqualsFile($path, '%PDF-data');

        unlink($path);
        rmdir(dirname($path));
        rmdir($dir);
    }

    public function test_it_writes_to_a_disk(): void
    {
        $disk = $this->createMock(Filesystem::class);
        $disk->expects($this->once())->method('put')->with('pdfs/file.pdf', '%PDF-data')->willReturn(true);

        $filesystem = $this->createMock(Factory::class);
        $filesystem->expects($this->once())->method('disk')->with('s3')->willReturn($disk);

        (new PdfWriter($filesystem))->write('%PDF-data', 'pdfs/file.pdf', 's3');
    }

    public function test_a_failed_disk_write_throws(): void
    {
        $disk = $this->createStub(Filesystem::class);
        $disk->method('put')->willReturn(false);
        $filesystem = $this->createStub(Factory::class);
        $filesystem->method('disk')->willReturn($disk);

        $this->expectException(PdfGenerationException::class);

        (new PdfWriter($filesystem))->write('%PDF-data', 'pdfs/file.pdf', 's3');
    }
}

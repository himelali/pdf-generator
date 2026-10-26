<?php

namespace Himelali\PdfGenerator\Tests\Unit\Output;

use Himelali\PdfGenerator\Output\PdfResponseFactory;
use PHPUnit\Framework\TestCase;

class PdfResponseFactoryTest extends TestCase
{
    public function test_download_responses_are_attachments(): void
    {
        $response = (new PdfResponseFactory())->download('%PDF-data', 'report.pdf');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('%PDF-data', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('9', $response->headers->get('Content-Length'));
        $this->assertSame('attachment; filename=report.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_inline_responses_display_in_the_browser(): void
    {
        $response = (new PdfResponseFactory())->inline('%PDF-data', 'report.pdf');

        $this->assertSame('inline; filename=report.pdf', $response->headers->get('Content-Disposition'));
    }

    public static function filenames(): array
    {
        return [
            'chinese' => ['报告.pdf', "attachment; filename=document.pdf; filename*=utf-8''%E6%8A%A5%E5%91%8A.pdf"],
            'emoji' => ['📄.pdf', "attachment; filename=document.pdf; filename*=utf-8''%F0%9F%93%84.pdf"],
            'empty' => ['', 'attachment; filename=document.pdf'],
            'control characters' => ["evil\r\nSet-Cookie: x.pdf", 'attachment; filename="evilSet-Cookie: x.pdf"'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('filenames')]
    public function test_every_filename_produces_a_usable_header(string $filename, string $expected): void
    {
        $this->assertSame($expected, (new PdfResponseFactory())->download('x', $filename)->headers->get('Content-Disposition'));
    }

    public function test_unsafe_and_non_ascii_filenames_are_handled(): void
    {
        $disposition = (new PdfResponseFactory())->download('x', 'reports/Résumé.pdf')->headers->get('Content-Disposition');

        $this->assertStringContainsString('filename=reports-Resume.pdf', $disposition);
        $this->assertStringContainsString("filename*=utf-8''reports-R%C3%A9sum%C3%A9.pdf", $disposition);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\ContainerStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Containers listed in a file (or pasted) are moved to one status, e.g. "تم الفتح", after a preview. */
class ContainerBulkStatusTest extends TestCase
{
    use RefreshDatabase;

    private ContainerStatus $waiting;

    private ContainerStatus $opened;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->waiting = ContainerStatus::where('name_ar', 'ترقب الفتح')->firstOrFail();
        $this->opened = ContainerStatus::where('name_ar', 'تم الفتح')->firstOrFail();
        $this->container('TRKU4460703');
        $this->container('WFHU5161413');
        $this->container('ARKU8401675', $this->opened);
        $this->container('CAAU6412914');
    }

    private function container(string $number, ?ContainerStatus $status = null): Container
    {
        return Container::create(['container_no' => $number, 'container_status_id' => ($status ?? $this->waiting)->id]);
    }

    private function preview(array $input)
    {
        return $this->withHeader('Accept', 'application/json')->post('/containers/bulk-status/preview', $input);
    }

    private function statusOf(string $number): string
    {
        return Container::where('container_no', $number)->firstOrFail()->containerStatus->name_ar;
    }

    public function test_preview_of_pasted_text_sorts_containers_into_found_already_and_missing(): void
    {
        $text = "KIA K5 KNAG64J75S5353272 2025 10279187 trku 4460703 SALAM JALAL\n"
            ."FORD 1FTFW3L83TKD19249 2026 10279168 WFHU5161413\nHONDA ARKU8401675 and again TRKU4460703\nNISSAN QQQQ1234567 NYC053208787";

        $data = $this->preview(['text' => $text])->assertOk()->json();

        $this->assertSame($this->opened->id, $data['target_status_id']);
        $this->assertEqualsCanonicalizing(['TRKU4460703', 'WFHU5161413'], array_column($data['will_change'], 'container_no'));
        $this->assertSame(['ARKU8401675'], array_column($data['already'], 'container_no'));
        $this->assertSame(['QQQQ1234567'], $data['missing']);
    }

    public function test_preview_reads_containers_from_a_csv_file(): void
    {
        $csv = "model,vin,container\nKIA,KNAG64J75S5353272,TRKU4460703\nBMW,WBA83DA07SCU05111,caau6412914\n";

        $data = $this->preview(['file' => UploadedFile::fake()->createWithContent('cars.csv', $csv)])->assertOk()->json();

        $this->assertEqualsCanonicalizing(['TRKU4460703', 'CAAU6412914'], array_column($data['will_change'], 'container_no'));
    }

    public function test_preview_reads_containers_from_a_pdf_file(): void
    {
        $pdf = $this->pdfWithText('KIA K5 KNAG64J75S5353272 2025 10279187 WFHU5134716 WFHU5161413 SALAM JALAL');

        $data = $this->preview(['file' => UploadedFile::fake()->createWithContent('sheet.pdf', $pdf)])->assertOk()->json();

        $this->assertEqualsCanonicalizing(['WFHU5161413'], array_column($data['will_change'], 'container_no'));
        $this->assertSame(['WFHU5134716'], $data['missing']);
    }

    public function test_preview_without_any_container_number_is_rejected(): void
    {
        $this->preview(['text' => 'nothing useful here 12345'])->assertStatus(422);
        $this->preview([])->assertStatus(422);
    }

    public function test_apply_moves_only_the_listed_containers_to_the_chosen_status(): void
    {
        $this->withHeader('Accept', 'application/json')
            ->post('/containers/bulk-status', ['container_status_id' => $this->opened->id, 'container_nos' => ['TRKU4460703', 'WFHU5161413', 'NOPE1234567']])
            ->assertOk()
            ->assertJson(['updated' => 2, 'missing' => ['NOPE1234567']]);

        $this->assertSame('تم الفتح', $this->statusOf('TRKU4460703'));
        $this->assertSame('تم الفتح', $this->statusOf('WFHU5161413'));
        $this->assertSame('ترقب الفتح', $this->statusOf('CAAU6412914'));
    }

    public function test_apply_refuses_a_disabled_status(): void
    {
        $this->opened->update(['enabled' => false]);

        $this->withHeader('Accept', 'application/json')
            ->post('/containers/bulk-status', ['container_status_id' => $this->opened->id, 'container_nos' => ['TRKU4460703']])
            ->assertStatus(422);

        $this->assertSame('ترقب الفتح', $this->statusOf('TRKU4460703'));
    }

    /** A single-page PDF holding one line of text. */
    private function pdfWithText(string $text): string
    {
        $stream = "BT /F1 10 Tf 20 700 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset);

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }
}

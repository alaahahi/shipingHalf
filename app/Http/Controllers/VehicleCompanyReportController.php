<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\VinExtractor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class VehicleCompanyReportController extends Controller
{
    public function __invoke(Request $request, VinExtractor $extractor)
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:10240', 'extensions:pdf,xlsx,csv,txt'],
            'text' => ['nullable', 'string', 'max:200000'],
            'export' => ['nullable', 'boolean'],
        ]);
        try {
            $vins = array_unique(array_merge(
                $request->hasFile('file') ? $extractor->fromFile($request->file('file')) : [],
                $extractor->fromText((string) $request->input('text'))
            ));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['file' => 'تعذّرت قراءة الملف. تأكد من صيغته أو الصق أرقام الشواصي.']);
        }
        if (!$vins) throw ValidationException::withMessages(['file' => 'لم نجد أرقام شاصي صالحة من 17 خانة.']);

        $rows = [];
        foreach (array_chunk($vins, 400) as $batch) {
            $cars = Vehicle::with(['trader', 'consigneeTrader', 'location', 'container:id,container_no,bill_of_lading'])
                ->whereIn('vin', $batch)->get()->keyBy(fn ($car) => strtoupper($car->vin));
            foreach ($batch as $vin) {
                $car = $cars->get($vin);
                $company = $car?->consigneeTrader?->name ?: $car?->consignee_name;
                $rows[] = [
                    'vin' => $vin,
                    'match' => !$car ? 'غير موجود' : ($company ? 'مطابق' : 'بدون شركة'),
                    'company' => $company,
                    'phones' => implode(' / ', $car?->consigneeTrader?->phones() ?? []),
                    'trader' => $car?->trader?->name,
                    'traderPhones' => implode(' / ', $car?->trader?->phones() ?? []),
                    'vehicle' => $car ? trim("$car->year $car->make $car->model") : '',
                    'container' => $car?->container?->container_no,
                    'bl' => $car?->bill_of_lading ?: $car?->container?->bill_of_lading,
                    'crossing' => $car?->crossing_point,
                    'location' => $car?->location?->name_ar,
                ];
            }
        }
        if (!$request->boolean('export')) return response()->json($rows);

        $path = tempnam(sys_get_temp_dir(), 'companies-');
        abort_if($path === false, 500, 'تعذر إنشاء ملف التصدير المؤقت.');
        $options = new Options();
        foreach ([25, 18, 36, 36, 32, 36, 36, 20, 20, 22, 24] as $i => $width) $options->setColumnWidth($width, $i + 1);
        $writer = new Writer($options);
        $writer->openToFile($path);
        $view = (new SheetView)->withRightToLeft(true)->withFreezeRow(2);
        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('115E59');
        $writer->getCurrentSheet()->setName('السيارات')->setSheetView($view);
        $writer->addRow(Row::fromValuesWithStyle(['VIN','المطابقة','الشركة المستلمة','هاتف الشركة','الزبون / التاجر','هاتف التاجر','السيارة','الحاوية','BL','المعبر','الموقع'], $header));
        foreach ($rows as $row) $writer->addRow(Row::fromValues(array_values($row)));
        $writer->addNewSheetAndMakeItCurrent()->setName('ملخص الشركات')->setSheetView($view);
        $writer->addRow(Row::fromValuesWithStyle(['الشركة المستلمة','عدد السيارات','الهواتف'], $header));
        foreach (collect($rows)->groupBy(fn ($row) => $row['company'] ?: $row['match'])->sortByDesc(fn ($group) => $group->count()) as $name => $group) {
            $writer->addRow(Row::fromValues([(string) $name, $group->count(), $group->pluck('phones')->filter()->unique()->implode(' / ')]));
        }
        $writer->close();

        return response()->download($path, 'companies-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}

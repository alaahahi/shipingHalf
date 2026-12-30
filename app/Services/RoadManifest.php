<?php

namespace App\Services;

use App\Models\RoadBatch;
use App\Models\RoadShipment;
use App\Models\Vehicle;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class RoadManifest
{
    public const CROSSINGS = ['yellow' => 'حاج عمران', 'green' => 'إبراهيم خليل'];

    public function preview(array $groups, ?RoadBatch $batch = null, bool $lock = false): array
    {
        $vins = collect($groups)->flatMap(fn ($group) => array_column($group['rows'], 'vin'));
        $counts = $vins->countBy();
        $cars = collect();
        foreach ($vins->unique()->chunk(400) as $chunk) {
            $cars = $cars->union(Vehicle::with(['consigneeTrader','container','location'])
                ->whereIn('vin', $chunk->all())->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('vin'));
        }
        $existing = $batch ? RoadShipment::where('road_batch_id',$batch->id)->pluck('id','batch_position') : collect();
        foreach ($groups as $i => &$group) {
            $group['crossing'] = self::CROSSINGS[$group['color']] ?? null;
            $group['shipment'] = $existing->get($i+1);
            $group['ready'] = !$group['shipment'] && $group['crossing'] && count($group['rows']) === 6;
            foreach ($group['rows'] as &$row) {
                $vin = $row['vin'];
                $car = $cars->get($vin);
                $row['company'] = $car?->consigneeTrader?->name ?: $car?->consignee_name;
                $row['issue'] = match (true) {
                    !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/D', $vin) => 'شاصي غير صالح',
                    $counts[$vin] > 1 => 'شاصي مكرر',
                    !$car => 'غير موجود',
                    $group['shipment'] && $car->road_shipment_id == $group['shipment'] => null,
                    (bool)$car->road_shipment_id => 'مرتبط بنقلة أخرى',
                    in_array($car->status,['sold','delivered'],true) || $car->location?->is_delivery_default => 'مباع أو مسلّم',
                    $car->container_id && !$car->container?->allocation_locked_at => 'تكلفة الحاوية غير معتمدة',
                    default => null,
                };
                if ($row['issue']) $group['ready'] = false;
            }
            unset($row);
        }
        unset($group);
        return $groups;
    }

    public function excel(array $groups)
    {
        $options = new Options();
        foreach ([48,26,22,22,22,38] as $i=>$width) $options->setColumnWidth($width,$i+1);
        $style = (new Style)->withCellAlignment(CellAlignment::CENTER);
        $header = $style->withFontBold(true)->withBackgroundColor('A4C2F4');
        $red = $style->withBackgroundColor('FF5555');
        $path = tempnam(sys_get_temp_dir(),'road-');
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('النقل البري');
        $line = 0;
        foreach ($groups as $group) {
            $color = $group['color'];
            $fill = $style->withBackgroundColor(match ($color) {
                'yellow'=>'FFFF00', 'green'=>'6AA84F', 'red'=>'FF5555', default=>'EEEEEE',
            });
            if ($line) { $writer->addRow(Row::fromValues([' '], height:10)); $line++; }
            if ($color === 'red') {
                $options->mergeCells(0,$line+1,4,$line+1);
                $writer->addRow(Row::fromValuesWithStyle(['Yerde kalıyor','','','','','اسم الشركة المستلمة'],$header->withBackgroundColor('FF9900'),height:21));
            } else {
                $writer->addRow(Row::fromValuesWithStyle(['VEHICLS','VIN','BL','KONTEYNER NO','Crosser','اسم الشركة المستلمة'],$header,height:21));
            }
            $line++;
            foreach ($group['rows'] as $row) {
                $line++;
                $values = [$row['vehicle'],$row['vin'],$row['bl'],$row['container'],$row['crosser'],$row['company'] ?: ''];
                $styles = array_fill(0,6,$fill);
                if (strtolower($row['bl']) === 'ideal' && !$row['container']) {
                    $options->mergeCells(2,$line,3,$line);
                    $styles[2] = $styles[3] = $red;
                }
                $writer->addRow(Row::fromValuesWithStyles($values,$styles,height:20,detectFormulas:false));
            }
        }
        $writer->close();
        return response()->download($path,'road-manifest.xlsx',[
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}

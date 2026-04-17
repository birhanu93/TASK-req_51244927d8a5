<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IntentStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Intent;
use App\Models\Project;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function intents(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $format = $request->query('format', 'csv');

        $rows = [['id','project','category','member','status','submitted_at','first_response_at','closed_at','handling_time_seconds']];
        Intent::with(['project','user'])->orderBy('id')->chunk(500, function ($chunk) use (&$rows) {
            foreach ($chunk as $i) {
                $rows[] = [
                    $i->id, $i->project?->title, $i->project?->category, $i->user?->name,
                    IntentStatus::label($i->status),
                    $i->submitted_at?->toIso8601String(),
                    $i->first_response_at?->toIso8601String(),
                    $i->closed_at?->toIso8601String(),
                    $i->handling_time_seconds,
                ];
            }
        });

        AuditLog::record('report.export', null, ['kind' => 'intents', 'format' => $format]);

        return $format === 'xlsx' ? $this->xlsx('intents.xlsx', $rows) : $this->csv('intents.csv', $rows);
    }

    public function projects(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $format = $request->query('format', 'csv');
        $rows = [['id','title','category','owner','status','capacity','popularity','active_intents','created_at']];
        Project::with('owner')->orderBy('id')->chunk(500, function ($chunk) use (&$rows) {
            foreach ($chunk as $p) {
                $rows[] = [
                    $p->id, $p->title, $p->category, $p->owner?->name, $p->status,
                    $p->capacity, $p->popularity_score, $p->activeIntentCount(), $p->created_at?->toIso8601String(),
                ];
            }
        });
        AuditLog::record('report.export', null, ['kind' => 'projects', 'format' => $format]);
        return $format === 'xlsx' ? $this->xlsx('projects.xlsx', $rows) : $this->csv('projects.csv', $rows);
    }

    private function csv(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $r) fputcsv($out, $r);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    private function xlsx(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $ss = new Spreadsheet();
            $sheet = $ss->getActiveSheet();
            foreach ($rows as $r => $row) {
                foreach (array_values($row) as $c => $v) {
                    $sheet->setCellValue([$c + 1, $r + 1], $v);
                }
            }
            $writer = new Xlsx($ss);
            $writer->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}

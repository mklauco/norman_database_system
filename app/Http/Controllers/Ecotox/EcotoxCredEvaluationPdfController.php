<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\User;
use App\Services\Ecotox\CredEvaluationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class EcotoxCredEvaluationPdfController extends Controller
{
    public function __construct(private readonly CredEvaluationService $service) {}

    public function __invoke(string $recordId, int $userId): Response
    {
        $this->service->assertRole(auth()->user());

        $record = EcotoxFinal::query()->where('ecotox_id', $recordId)->first(['ecotox_id']);
        abort_if($record === null, 404);

        $expert = User::query()->find($userId, ['id', 'first_name', 'last_name']);
        abort_if($expert === null, 404);

        $built = $this->service->build($recordId, $userId);
        $final = $this->service->finalOf($recordId, $userId);
        $max = $final !== null ? (float) $final->cred_final_score_total : $built['totalMax'];

        $pdf = Pdf::loadView('ecotox.credevaluation.pdf', [
            'service' => $this->service,
            'recordId' => $recordId,
            'expert' => $expert,
            'built' => $built,
            'final' => $final,
            'max' => $max,
            'screeningPercent' => $this->service->percent($built['totalScreening'], $max),
            'scorePercent' => $this->service->percent(array_sum(array_column($built['mains'], 'pdfScore')), $max),
            'scoreOptions' => $this->service->scoreOptions(),
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('CRED_'.$recordId.'_'.$userId.'.pdf');
    }
}

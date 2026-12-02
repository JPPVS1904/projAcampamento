<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PreRegistration;
use App\Services\SubscriptionApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct(
        private readonly SubscriptionApprovalService $approvalService,
    ) {}

    /**
     * Lista os campistas que já enviaram respostas no formulário para visualização pela equipe.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'activity_id' => 'required|integer|exists:activities,id',
        ]);

        $query = PreRegistration::with(['user', 'campingPreRegistration', 'answers.question', 'activity.activitable'])
            ->where('activity_id', $request->activity_id)
            ->where('subscription_type', 'Campista')
            ->whereHas('campingPreRegistration', function ($q) {
                $q->where('is_quitter', false);
            })
            ->whereHas('answers');

        if ($search = $request->input('search')) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('cpf', 'like', "%{$search}%");
            });
        }

        $paginated = $query->paginate(20);

        $paginated->getCollection()->transform(function (PreRegistration $preReg) {
            $isApto = $this->approvalService->isApto($preReg);

            if ($preReg->campingPreRegistration && (bool) $preReg->campingPreRegistration->is_approved !== $isApto) {
                $preReg->campingPreRegistration->update(['is_approved' => $isApto]);
            }

            $preReg->setAttribute('is_apto', $isApto);

            return $preReg;
        });

        return response()->json($paginated);
    }
}

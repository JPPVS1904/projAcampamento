<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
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
                $q->where('is_quitter', false)
                    ->whereNotNull('selection_method_id');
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

        $paginated->getCollection()->transform(function (PreRegistration $preReg) use ($request) {
            $isApto = $this->approvalService->isApto($preReg);

            if ($preReg->campingPreRegistration && (bool) $preReg->campingPreRegistration->is_approved !== $isApto) {
                $preReg->campingPreRegistration->update(['is_approved' => $isApto]);
            }

            $data = $preReg->toArray();
            $data['is_apto'] = $isApto;
            $data['user'] = $preReg->user ? UserResource::make($preReg->user)->resolve($request) : null;

            return $data;
        });

        return response()->json($paginated);
    }
}

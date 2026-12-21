<?php

namespace App\Modules\Order\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Order\Http\Requests\CheckoutRequest;
use App\Modules\Order\Http\Requests\SimulatePaymentRequest;
use App\Modules\Order\Http\Resources\OrderResource;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(private OrderService $service) {}

    public function checkout(CheckoutRequest $request): JsonResponse
    {
        $orders = $this->service->checkout($request->user(), (int) $request->validated()['address_id']);

        return OrderResource::collection($orders)->response()->setStatusCode(201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = $request->user()->orders()
            ->with(['store', 'items'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate((int) $request->query('per_page', 15))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load(['store', 'items', 'payment', 'user']));
    }

    public function cancel(Order $order): OrderResource
    {
        Gate::authorize('cancel', $order);

        return new OrderResource($this->service->cancel($order));
    }

    public function simulatePayment(SimulatePaymentRequest $request, Order $order): OrderResource
    {
        Gate::authorize('pay', $order);

        return new OrderResource($this->service->simulatePayment($order, $request->validated()['result']));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Domain\ClientManagement\Actions\CreateMedicalClientAction;
use App\Domain\ClientManagement\Actions\ManageClientOfficeAction;
use App\Domain\ClientManagement\Actions\ManageClientStaffAction;
use App\Domain\ClientManagement\Actions\RecordClientPaymentAction;
use App\Domain\ClientManagement\Actions\UpdateMedicalClientAction;
use App\Domain\ClientManagement\DTOs\ClientOfficeDTO;
use App\Domain\ClientManagement\DTOs\ClientStaffDTO;
use App\Domain\ClientManagement\DTOs\MedicalClientDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreClientOfficeRequest;
use App\Http\Requests\Admin\StoreClientPaymentRequest;
use App\Http\Requests\Admin\StoreClientStaffRequest;
use App\Http\Requests\Admin\StoreMedicalClientRequest;
use App\Http\Requests\Admin\UpdateMedicalClientRequest;
use App\Models\ClientOffice;
use App\Models\ClientStaff;
use App\Models\MedicalClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MedicalClientController extends Controller
{
    public function index(Request $request): Response
    {
        $query = MedicalClient::with(['user:id,name,email', 'organization:id,name'])
            ->withCount(['offices', 'staff' => fn ($q) => $q->where('is_active', true)]);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('display_name', 'like', "%{$search}%")
                  ->orWhere('business_name', 'like', "%{$search}%")
                  ->orWhere('email_contact', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($plan = $request->input('plan')) {
            $query->where('plan', $plan);
        }

        $clients = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $stats = [
            'total' => MedicalClient::count(),
            'active' => MedicalClient::where('status', 'active')->count(),
            'trial' => MedicalClient::where('status', 'trial')->count(),
            'mrr' => MedicalClient::where('status', 'active')->sum('monthly_rate'),
        ];

        return Inertia::render('Admin/Clients/Index', [
            'clients' => $clients,
            'filters' => $request->only('search', 'status', 'plan'),
            'stats' => $stats,
        ]);
    }

    public function show(MedicalClient $client): Response
    {
        $client->load([
            'user:id,name,email',
            'organization:id,name',
            'offices' => fn ($q) => $q->orderByDesc('is_primary'),
            'staff' => fn ($q) => $q->with('user:id,name,email', 'office:id,name'),
            'customTemplates' => fn ($q) => $q->with('requester:id,name', 'assignee:id,name')->latest(),
            'payments' => fn ($q) => $q->latest('paid_at'),
        ]);

        return Inertia::render('Admin/Clients/Show', [
            'client' => $client,
        ]);
    }

    public function store(StoreMedicalClientRequest $request, CreateMedicalClientAction $action): RedirectResponse
    {
        $dto = MedicalClientDTO::fromRequest($request);
        $action->execute($dto);

        return redirect()->route('v2.admin.clients.index')->with('success', 'Cliente creado exitosamente.');
    }

    public function update(UpdateMedicalClientRequest $request, MedicalClient $client, UpdateMedicalClientAction $action): RedirectResponse
    {
        $dto = MedicalClientDTO::fromRequest($request);
        $action->execute($client, $dto);

        return back()->with('success', 'Cliente actualizado exitosamente.');
    }

    public function storeOffice(StoreClientOfficeRequest $request, MedicalClient $client, ManageClientOfficeAction $action): RedirectResponse
    {
        $dto = ClientOfficeDTO::fromRequest($request, $client->id);
        $action->create($dto);

        return back()->with('success', 'Consultorio creado exitosamente.');
    }

    public function updateOffice(StoreClientOfficeRequest $request, MedicalClient $client, ClientOffice $office, ManageClientOfficeAction $action): RedirectResponse
    {
        $dto = ClientOfficeDTO::fromRequest($request, $client->id);
        $action->update($office, $dto);

        return back()->with('success', 'Consultorio actualizado exitosamente.');
    }

    public function destroyOffice(MedicalClient $client, ClientOffice $office): RedirectResponse
    {
        $office->delete();

        return back()->with('success', 'Consultorio eliminado exitosamente.');
    }

    public function storeStaff(StoreClientStaffRequest $request, MedicalClient $client, ManageClientStaffAction $action): RedirectResponse
    {
        $dto = ClientStaffDTO::fromRequest($request, $client->id);
        $action->addStaff($dto);

        return back()->with('success', 'Personal agregado exitosamente.');
    }

    public function destroyStaff(MedicalClient $client, ClientStaff $staff, ManageClientStaffAction $action): RedirectResponse
    {
        $action->removeStaff($staff);

        return back()->with('success', 'Personal desactivado exitosamente.');
    }

    public function storePayment(StoreClientPaymentRequest $request, MedicalClient $client, RecordClientPaymentAction $action): RedirectResponse
    {
        $action->execute([
            ...$request->validated(),
            'medical_client_id' => $client->id,
            'recorded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Pago registrado exitosamente.');
    }
}

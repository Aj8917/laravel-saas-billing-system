<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\companyDetailsRequest;
use App\Jobs\SendWelcomeEmailJob;
use App\Mail\PremiumWelcomeMail;
use App\Models\BasicInvoice;
use App\Models\CompanyDetail;
use App\Models\Plan;
use App\Models\ProInvoice;
use App\Models\Subscriptions;
use App\Models\Tenant;
use App\Models\TenantUserAccess;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VendorOffer;
use App\Services\DisableSubVendorService;
use Auth;
use DB;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Validator;
use Carbon\Carbon;

class UserController extends Controller
{
    use Notifiable;
    public function singin(Request $request, DisableSubVendorService $disableSubVendorService)
    {

        $credentials = $request->only('email', 'password');

        if (Auth::guard('web')->attempt($credentials)) {
            $user = Auth::user();
            $token = $user->createToken('auth_token')->plainTextToken;

            $company = CompanyDetail::with('tenant')->where('tenant_id', $user->tenant_id)->first();
            // $plan = Subscriptions::with('tenant')
            //     ->where('tenant_id', $user->tenant_id)->first();

            $plan = $user->tenant->subscription;
            //  \Log::info('Role  '.$user->role->name );
            
            if ($user->role->name !="Admin" && $plan->end_date->isPast()) {
                $disableSubVendorService->disableUser(
                    $user->tenant_id,
                    'Plan Expired'
                );

                return response()->json([
                    'message' => "Your subscription for {$plan->plan->name} has expired!",
                    'activationID' => encrypt($user->tenant_id),
                    'subVendor' => $user->parent_id !== null,
                ], 403);
            }

            return response()->json([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $user->name,
                'role' => $user->role->name,
                'plan' => $plan->plan->name,
                'company_name' => $company->tenant->business_name,
                'permissions' => $user->role?->getCachedPermissions(true) ?? [],
            ]);

        }

        return response()->json(['errors' => 'Invalid Credential please check again!'], 401);


    }//singin
    public function signup(Request $request)
    {
        //return response()->json($request->all());
        // dd($request->all());
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'regex:/^[A-Za-z\s]+$/'],
            'email' => ['required', 'email', 'unique:users,email'],
            'company_name' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'min:8',
                'regex:/[A-Z]/',         // at least one uppercase
                'regex:/[a-z]/',         // at least one lowercase
                'regex:/[0-9]/',         // at least one digit
                'regex:/[@$!%*?&\-]/'    // at least one special char (hyphen included safely)
            ],
        ], [
            'name.regex' => 'Name must only contain letters and spaces.',
            'password.regex' => 'Password must have at least 1 uppercase, 1 lowercase, 1 digit, and 1 special character.',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $tenant = Tenant::create(['business_name' => $request->company_name]);

        // Hash the password before storing
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'tenant_id' => $tenant->id,
            'password' => Hash::make($request->password),
            'role_id' => 2,
        ]);

        return response()->json([
            'success' => 'User Created!',
            'tenant_id' => encrypt($tenant->id)
        ], 201);
    }//signup

    public function planSelection(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tenant_id' => ['required'],
            'plan_id' => ['required', 'exists:plans,id'],
            'status' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $tenantId = decrypt($request->tenant_id);
        // ----------------------------Fetch the plan from the database------------------------
        $plan = Plan::where('id', $request->plan_id)
            ->where('name', $request->planName)
            ->first();

        if (!$plan) {
            return response()->json(['error' => 'Plan not found'], 404);
        }

        //------------------------------premimum mail----------------------------------------
        if ($plan->id == 3 && $plan->name === "Premium") {
            $user = User::whereTenantId($tenantId)
                ->whereRoleId(2)
                ->first();

            if ($user) {
                // Mail::to($user->email)->send(new PremiumWelcomeMail($user));
                SendWelcomeEmailJob::dispatch($user);
            }
        }
        //------------------------------subscrioption details --------------------------------
        $now = Carbon::now(); // Server time
        $startDate = $now;

        // Set end date based on plan name
        if (strtolower($plan->name) === 'basic') {
            $endDate = $now->copy()->addDays(7);
        } else {
            $endDate = $now->copy()->addMonth();
        }

        $nextBillingDate = $endDate->copy();

        // Insert subscription into the database
        DB::table('subscriptions')->insert([
            'tenant_id' => $tenantId,
            'plan_id' => $request->plan_id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'next_billing_date' => $nextBillingDate,
            'is_active' => true,
            'status' => $request->status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => 'Plan selected successfully'], 200);
    }//planselection

    public function updateTaxPercentage(Request $request)
    {
        $validated = $request->validate([
            'taxPercentage' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $company = CompanyDetail::where('tenant_id', Auth::user()->tenant_id)->first();

        if (!$company) {
            return response()->json([
                'message' => 'Company details not found.',
            ], 404);
        }

        if ($company->taxType === 'no_tax') {
            $company->update(['taxPercentage' => 0]);

            return response()->json([
                'success' => 'No tax is applicable.',
                'taxPercentage' => 0,
            ]);
        }

        $company->update([
            'taxPercentage' => $validated['taxPercentage'],
        ]);

        return response()->json([
            'success' => 'Tax percentage updated successfully.',
            'taxPercentage' => (float) $company->taxPercentage,
        ]);
    }

    public function companyDetails(CompanyDetailsRequest $request)
    {
        DB::beginTransaction();

        try {


            // Replace tenant_id with decrypted one

            $data = $request->validated();

            // Replace the encrypted tenant_id with the decrypted one


            // Create the company detail record
            CompanyDetail::create($data);

            DB::commit();

            return response()->json([
                'message' => 'Company details saved successfully!'
            ], 201);

        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            DB::rollBack();

            return response()->json([
                'error' => 'Invalid tenant_id provided',
                'message' => $e->getMessage()
            ], 403); // Forbidden
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'error' => 'Failed to save company details',
                'message' => $e->getMessage()
            ], 500);
        }
    }//companyDetails

    public function dashboardDetails()
    {
        $user = Auth::user();

        // $plan = Subscriptions::with('tenant')
        //     ->where('tenant_id', $user->tenant_id)
        //     ->first();
        $plan = $user->tenant->subscription;
        $details = [
            'name' => 'user',
            'orders' => 0,
            'revenue' => 0,
            'total_tax' => 0,
        ];

        if ($plan->plan->name == "Basic") {
            $summary = BasicInvoice::summaryForVendor($user->id)->first();

            if ($summary) {
                $details = [
                    'name' => $user->name,
                    'orders' => (int) ($summary?->orders ?? 0),
                    'revenue' => (float) ($summary->revenue ?? 0),
                    'total_tax' => (float) ($summary->total_tax ?? 0),
                ];
            }
        }

        // if ($plan->plan->name == "Pro" || $plan->plan->name == "Premium") {
        if ($plan->plan->name !== "Basic") {
            $vendorIds = $user->parent_id
                ? [$user->parent_id, $user->id]
                : [$user->id];
            $summary = ProInvoice::whereHas(
                'offer',
                fn($q) =>
                $q->whereIn('vendor_id', $vendorIds)
            )
                ->selectRaw('COUNT(DISTINCT invoice_no) as orders, SUM(subtotal) as revenue, SUM(tax_total) as total_tax')
                ->first();

            // Start $details with summary info
            $details = [
                'name' => $user->name,
                'orders' => (int) ($summary->orders ?? 0),
                'revenue' => (float) ($summary->revenue ?? 0),
                'total_tax' => (float) ($summary->total_tax ?? 0),
            ];

            // Add low stock data
            $low_stock = VendorOffer::with('variant.product')
                ->whereIn('vendor_id', $vendorIds)
                ->where('stock_qty', '<', 5)
                ->select('id', 'variant_id', 'stock_qty')
                ->get();

            $details['low_stock'] = $low_stock->map(function ($item) {
                return [
                    'product_name' => $item->variant->product->name ?? 'N/A',
                    'stock_qty' => $item->stock_qty,
                ];
            });
            if ($plan->plan->name === "Premium") {

                $invoices = ProInvoice::with('offer.variant.product')
                    ->whereHas('offer.variant.product', fn($q) => $q->whereIn('vendor_id', $vendorIds))
                    ->get();

                $details['sellchart'] = $invoices
                    ->groupBy('issued_at') //Laravel Collection feature NOT a database query.
                    ->map(function ($dailyInvoices, $issuedAt) {

                        return $dailyInvoices
                            ->groupBy(fn($invoice) => $invoice->offer->variant->product->name)
                            ->map(function ($productInvoices, $productName) use ($issuedAt) {

                                return [
                                    'issued_at' => $issuedAt,
                                    'product_name' => $productName,
                                    'total_quantity' => $productInvoices->sum('sell_quantity'),
                                ];

                            })->values();

                    })
                    ->flatten(1) //Removes nested arrays
                    ->values();//Resets array indexes

            }

        }

        return response()->json(['details' => $details]);


    }//dashboardDetails



    public function adminDashboardDetails()
    {
        $user = Auth::user();

        // Authorization check
        if ($user->role['id'] !== 1) {
            return response()->json(['error' => "No Access!"], 401);
        }

        // Ticket counts (single query optimization)
        $ticketCounts = Ticket::selectRaw("
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_tickets,
            SUM(CASE WHEN status = 'close' THEN 1 ELSE 0 END) as close_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as progress_tickets
           
        ")->first();

        // Users data
        $users = User::with('tenant.subscription.plan')

            ->whereNull('parent_id')
            ->where('role_id', '!=', 1)
            ->select('id', 'name', 'email', 'tenant_id')
            ->paginate(50);
        // Clean response

        $users = $users->map(function ($user) {
            return [
                // 'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'business_name' => data_get($user, 'tenant.business_name'),
                'plan_name' => data_get($user, 'tenant.subscription.plan.name'),
                'expire_date' => Carbon::parse(
                    data_get($user, 'tenant.subscription.end_date')
                )->toDateString(),
            ];
        });
        $details = [
            'open_tickets' => (int) $ticketCounts->open_tickets,
            'close_tickets' => (int) $ticketCounts->close_tickets,
            'progress_tickets' => (int) $ticketCounts->progress_tickets,
            'users_details' => $users
        ];

        return response()->json(['details' => $details]);
    }//adminDashboardDetails
    //-------------------------------------------------- Business Account ----------------------------------------------------------


    public function fetchComapnyDetails()
    {
        $user = Auth::user();

        $company_details = Tenant::with([
            'companyDetails',
            'activeSubVendors',
            'tenantUserAccess'
        ])
            ->where('id', $user->tenant_id)
            ->first();
        return response()->json(['details' => $company_details]);
    }//fetchComapnyDetails

    public function addSubVendor(Request $request)
    {
        $user = Auth::user();
        $plan = $user->tenant->subscription->plan->name;
        $subVendorCount = count($user->subVendors ?? []);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'regex:/^[A-Za-z\s]+$/'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                'min:8',
                'regex:/[A-Z]/',         // at least one uppercase
                'regex:/[a-z]/',         // at least one lowercase
                'regex:/[0-9]/',         // at least one digit
                'regex:/[@$!%*?&\-]/'    // at least one special char (hyphen included safely)
            ],
            'confirmPassword' => ['required', 'same:password'],
        ], [
            'name.regex' => 'Name must only contain letters and spaces.',
            'password.regex' => 'Password must have at least 1 uppercase, 1 lowercase, 1 digit, and 1 special character.',
            'confirmPassword.same' => 'Confirm password must match the password',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        // Define plan limits in one place
        $planLimits = [
            'Premium' => 6,
            'Pro' => 3,
        ];
        // Get allowed limit for current plan
        $limit = $planLimits[$plan] ?? 0;

        if ($subVendorCount >= $limit) {
            return response()->json([
                'errors' => 'User limit crossed! Please contact support for more details.'
            ], 422);
        }



        // Hash the password before storing
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'tenant_id' => $user->tenant->id,
            'password' => Hash::make($request->password),
            'parent_id' => $user->id,
            'role_id' => 3,
        ]);

        return response()->json([
            'success' => 'User Created!',
        ], 201);


    }//addSubVendor
    public function activateSubVendor($id)
    {
        try {
            // Decrypt the ID received from React
            $decryptedId = decrypt($id);
            $user = Auth::user();

            $subscription = $user->tenant->subscription;
            // Find the sub-vendor
            $tenantUserAccess = TenantUserAccess::where('user_id', $decryptedId)
                ->where('tenant_id', $user->tenant_id)
                ->first();


            if (!$subscription || !$subscription->plan) {
                return response()->json([
                    'message' => 'No active subscription plan found.',
                ], 403);
            }

            $planName = $subscription->plan->name;

            // Plan activation limits
            $planLimits = [
                'Basic' => 0,
                'Pro' => 2,
                'Premium' => 5,
            ];

            $planLimit = $planLimits[$planName] ?? 0;

            // Already active - don't count it again
            if ($tenantUserAccess->status === 'active') {
                return response()->json([
                    'message' => 'User is already active.',
                    'status' => 'active',
                    'plan' => $planName,
                    'active_users' => TenantUserAccess::where('tenant_id', $user->tenant_id)
                        ->where('status', 'active')
                        ->count(),
                    'limit' => $planLimit,
                ], 200);
            }

            // Count currently active users
            $activeUsers = TenantUserAccess::where('tenant_id', $user->tenant_id)
                ->where('status', 'active')
                ->count();

            // Check plan limit
            if ($activeUsers >= $planLimit) {
                return response()->json([
                    'message' => 'Plan user limit reached.',
                    'plan' => $planName,
                    'limit' => $planLimit,
                    'active_users' => $activeUsers,
                ], 422);
            }

            // Activate user
            $tenantUserAccess->update([
                'status' => 'active',
                'reason' => "payment"
            ]);

            return response()->json([
                'message' => 'User activated successfully.',
                'plan' => $planName,
                'active_users' => $activeUsers + 1,
                'limit' => $planLimit,
            ], 200);

        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {

            \Log::warning('Invalid encrypted sub-vendor ID', [
                'id' => $id,
            ]);

            return response()->json([
                'message' => 'Invalid user ID.',
            ], 400);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {

            return response()->json([
                'message' => 'Sub-vendor not found.',
            ], 404);

        } catch (\Exception $e) {

            \Log::error('Sub-vendor activation failed', [
                'error' => $e->getMessage(),
                'id' => $id,
            ]);

            return response()->json([
                'message' => 'Something went wrong. Please try again later.',
            ], 500);
        }
    }//activateSubVendor

}//UserController

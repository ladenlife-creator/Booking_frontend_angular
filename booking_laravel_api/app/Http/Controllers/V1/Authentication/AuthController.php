<?php

namespace App\Http\Controllers\V1\Authentication;

use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserRegisterRequest;
use App\Models\V1\Customer\Customer;
use App\Models\V1\Customer\CustomerAddress;
use App\Models\V1\Tenant\Tenant;
use App\Models\V1\Tenant\TenantUser;
use App\Models\V1\User\User;
use App\Services\TenantManager;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Twilio\Rest\Client;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthController extends Controller
{
    protected TenantManager $tenantManager;

    /**
     * Construtor - adiciona middleware de autenticação apenas para métodos específicos
     */
    public function __construct(TenantManager $tenantManager)
    {
        $this->middleware('auth:api', ['except' => ['login', 'createUser', 'validateToken']]);
        $this->tenantManager = $tenantManager;
    }

    /**
     * Register a new user
     *
     * @param UserRegisterRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function createUser(UserRegisterRequest $request)
    {
        try {
            $authenticatedUser = Auth::guard('api')->user();
            $validatedData = $request->validated();

            // Obter role customer
            $customerRole = Role::where('name', 'customer')->first();
            if (!$customerRole) {
                return response()->json([
                    'success' => false,
                    'message' => 'Role "customer" não encontrada no sistema.',
                    'data' => null
                ], 500);
            }

            // Determinar role_id baseado no status de autenticação
            if (!$authenticatedUser) {
                // Usuário não autenticado - sempre criar como customer
                $roleId = $customerRole->id;
                $shouldCreateCustomer = true;
            } else {
                // Usuário autenticado - verificar permissões
                if (!$authenticatedUser->can('create users')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Você não tem permissão para criar usuários.',
                        'data' => null
                    ], 403);
                }

                // Usar role_id fornecida ou customer como padrão
                $roleId = $validatedData['role_id'] ?? $customerRole->id;

                // Verificar se a role solicitada existe
                $requestedRole = Role::findById($roleId, 'api');
                if (!$requestedRole) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Role especificada não encontrada.',
                        'data' => null
                    ], 400);
                }

                // Criar customer apenas se role for "customer"
                $shouldCreateCustomer = ($requestedRole->name === 'customer');
            }

            // Determine identifier type (email or phone)
            $identifierType = filter_var($validatedData['identifier'], FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

            // Generate a random password
            // $password = $this->generateRandomPassword();
            if($validatedData['role_id'] == 5 || $validatedData['role_id'] == 2){
                $password = $validatedData['password'];
            } else {
                $password = $this->generateRandomPassword();
            }

            // Get current tenant context
            $currentTenantId = $this->tenantManager->getTenantId() ?? $validatedData['tenant_id'] ?? null;

            // Create user
            $user = User::create([
                'name' => $validatedData['name'],
                'identifier' => $validatedData['identifier'],
                'identifier_type' => $identifierType,
                'password' => Hash::make($password),
                'phone' => $validatedData['phone'] ?? null,
                'gender' => $validatedData['gender'] ?? null,
                'avatar_url' => $validatedData['avatar_url'] ?? null,
                'is_active' => true,
                'role_id' => $roleId,
                'tenant_id' => $currentTenantId, // Tenant principal do usuário
            ]);

            // Assign role to user
            $role = Role::findById($roleId, 'api');
            if ($role) {
                $user->assignRole($role);
            }

            // Associate user with tenant if tenant_id is provided
            if ($currentTenantId) {
                TenantUser::firstOrCreate([
                    'user_id' => $user->id,
                    'tenant_id' => $currentTenantId,
                ], [
                    'role_id' => $roleId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $customer = null;

            // Create customer if role is "customer"
            if ($shouldCreateCustomer) {
                // Parse name into first_name and last_name
                $nameParts = explode(' ', trim($validatedData['name']), 2);
                $firstName = $nameParts[0];
                $lastName = isset($nameParts[1]) ? $nameParts[1] : '';

                // Prepare customer data
                $customerData = [
                    'user_id' => $user->id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $validatedData['phone'] ?? null,
                    'gender' => $validatedData['gender'] ?? null,
                    'date_of_birth' => $validatedData['date_of_birth'] ?? null,
                    'is_global' => $validatedData['is_global'] ?? !$currentTenantId, // Se não tem tenant, é global
                ];

                // Set email if identifier is email
                if ($identifierType === 'email') {
                    $customerData['email'] = $validatedData['identifier'];
                    $customerData['email_verified_at'] = now(); // Auto-verify on creation
                }

                // Create customer
                $customer = Customer::create($customerData);

                // If has tenant, add customer to tenant
                if ($currentTenantId && !$customer->is_global) {
                    $customer->addToTenant($currentTenantId, [
                        'status' => 'active',
                        'notes' => 'Customer criado via registro de usuário',
                    ]);
                }

                // Create address if provided
                if (isset($validatedData['address']) && is_array($validatedData['address'])) {
                    $addressData = $validatedData['address'];

                    CustomerAddress::create([
                        'customer_id' => $customer->id,
                        'tenant_id' => ($addressData['is_global'] ?? false) ? null : $currentTenantId,
                        'type' => $addressData['type'] ?? 'home',
                        'street_address' => $addressData['street_address'],
                        'city' => $addressData['city'],
                        'state' => $addressData['state'],
                        'postal_code' => $addressData['postal_code'],
                        'country' => $addressData['country'] ?? 'MZ',
                        'is_default' => $addressData['is_default'] ?? true,
                        'is_global' => $addressData['is_global'] ?? !$currentTenantId,
                    ]);
                }

                // Load customer relationships for response
                $customer->load([
                    'user',
                    'addresses',
                    'customerTenants' => function ($q) use ($currentTenantId) {
                        if ($currentTenantId) {
                            $q->where('tenant_id', $currentTenantId);
                        }
                    }
                ]);
            }

            // Send welcome message with credentials
            try {
                if ($identifierType === 'email') {
                    $this->sendWelcomeEmail($user, $password);
                } else {
                    $this->sendWelcomeSMS($user, $password);
                }
            } catch (Exception $e) {
                // Log error but don't fail the registration
                Log::warning('Failed to send welcome message', [
                    'user_id' => $user->id,
                    'identifier' => $user->identifier,
                    'error' => $e->getMessage()
                ]);
            }

            // Prepare response data
            $responseData = [
                'user' => $user,
                'role' => $role->name,
                'is_customer' => $shouldCreateCustomer,
            ];

            if ($customer) {
                $responseData['customer'] = $customer;

                // Add tenant-specific info if applicable
                if ($currentTenantId && $customer->customerTenants->isNotEmpty()) {
                    $customerTenant = $customer->customerTenants->first();
                    $responseData['tenant_specific'] = [
                        'customer_number' => $customerTenant->customer_number,
                        'status' => $customerTenant->status,
                        'notes' => $customerTenant->notes,
                        'joined_at' => $customerTenant->joined_at,
                    ];
                }
            }

            $message = $shouldCreateCustomer
                ? 'Usuário e customer registrados com sucesso.'
                : 'Usuário registrado com sucesso.';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $responseData
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao registrar o usuário. Por favor, tente novamente.',
                'data' => $e->getMessage()
            ], 500);
        }
    }
    /**
     * Login user and create token
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        try {
            $request->validate([
                'identifier' => 'required|string',
                'password' => 'required|string',
                'tenant_id' => 'nullable|exists:tenants,id'
            ]);

            $credentials = [
                'identifier' => $request->identifier,
                'password' => $request->password,
            ];

            Log::info('Attempting login for identifier: ' . $request->identifier);
            if (!$token = auth('api')->attempt($credentials)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Credenciais inválidas.',
                    'data' => null
                ], 401);
            }

            $user = auth('api')->user();
            $userData = $user->toArray();

            // Carregar os roles do usuário
            $userData['roles'] = $user->roles->toArray();

            // Verificar o papel do usuário e obter o tenant_id apropriado
            $role = $user->getRole();
            $roleName = $role ? $role->name : null;

            if ($roleName) {
                if ($roleName === 'superadmin') {
                    // Superadmin não tem tenant específico
                    $userData['tenant_id'] = null;
                } elseif ($roleName === 'owner') {
                    // Owner é dono do tenant, buscar tenant onde ele é owner
                    $tenant = $user->ownedTenants()->first();
                    $userData['tenant_id'] = $tenant ? $tenant->id : null;
                } else {
                    // Para outros papéis, ou usa o tenant_id fornecido ou busca na tabela tenant_users
                    if ($request->has('tenant_id')) {
                        // Verificar se o usuário pertence ao tenant fornecido
                        $tenantUser = TenantUser::where('user_id', $user->id)
                            ->where('tenant_id', $request->tenant_id)
                            ->whereNull('deleted_at')
                            ->first();

                        if (!$tenantUser) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Usuário não está associado a este tenant.',
                                'data' => null
                            ], 403);
                        }

                        $userData['tenant_id'] = $request->tenant_id;
                    } else {
                        // Busca o primeiro tenant ao qual o usuário pertence
                        $tenantUser = TenantUser::where('user_id', $user->id)
                            ->whereNull('deleted_at')
                            ->first();
                        $userData['tenant_id'] = $tenantUser ? $tenantUser->tenant_id : null;
                    }
                }
            } else {
                $userData['tenant_id'] = null;
            }

            return response()->json([
                'success' => true,
                'message' => 'Login efetuado com sucesso.',
                'data' => [
                    'access_token' => $token,
                    'token_type' => 'bearer',
                    'expires_in' => auth('api')->factory()->getTTL() * 60,
                    'user' => $userData
                ]
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao tentar fazer login. Por favor, tente novamente.',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get the authenticated User
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function me()
    {
        try {
            $user = auth('api')->user();
            $userData = $user->toArray();

            // Carregar os roles do usuário
            $userData['roles'] = $user->roles->toArray();

            // Verificar o papel do usuário e obter o tenant_id apropriado
            $roleName = $this->getUserPrimaryRole($user);

            if ($roleName) {
                if ($roleName === 'superadmin') {
                    // Superadmin não tem tenant específico
                    $userData['tenant_id'] = null;
                } elseif ($roleName === 'owner') {
                    // Owner é dono do tenant, buscar tenant onde ele é owner
                    $tenant = Tenant::where('owner_id', $user->id)->first();
                    $userData['tenant_id'] = $tenant->id;
                    Log::info('Tessssssssssnannt', ['tenant' => $tenant, 'user'=>$user ]);


                } else {
                    // Para outros papéis, busca na tabela tenant_users
                    $tenantUser = TenantUser::where('user_id', $user->id)
                        ->whereNull('deleted_at')
                        ->first();
                    $userData['tenant_id'] = $tenantUser ? $tenantUser->tenant_id : null;
                }
            } else {
                $userData['tenant_id'] = null;
            }

            Log::info('Tenannt', ['tenant' => $userData['tenant_id'], 'user'=>$user ]);
            return response()->json([
                'success' => true,
                'message' => 'Dados do usuário recuperados com sucesso.',
                'data' => $userData
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao obter as informações do usuário.',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Log the user out (Invalidate the token)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        try {
            auth('api')->logout();

            return response()->json([
                'success' => true,
                'message' => 'Sessão terminada com sucesso.',
                'data' => null
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao encerrar a sessão.',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Refresh a token
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        try {
            return $this->respondWithToken(auth('api')->refresh(), 'Token renovado com sucesso.', true);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao atualizar o token.',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Validar um token.
     */
    public function validateToken(Request $request)
    {
        try {
            $request->validate([
                'access_token' => 'required|string'
            ]);

            $token = $request->input('access_token');

            if (! $user = JWTAuth::setToken($token)->getPayload()->get('sub')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Token inválido ou expirado.',
                    'data' => null
                ], 403);
            }

            $user = JWTAuth::setToken($token)->authenticate();

            // Carregar os roles do usuário
            $userData = $user->toArray();
            $userData['roles'] = $user->roles->toArray();

            // Obter tenant_id apropriado
            $role = $user->getRole();
            $roleName = $role ? $role->name : null;

            if ($roleName) {
                if ($roleName === 'superadmin') {
                    // Superadmin não tem tenant específico
                    $userData['tenant_id'] = null;
                } elseif ($roleName === 'owner') {
                    // Owner é dono do tenant, buscar tenant onde ele é owner
                    $tenant = $user->ownedTenants()->first();
                    $userData['tenant_id'] = $tenant ? $tenant->id : null;
                } else {
                    // Para outros papéis, busca na tabela tenant_users
                    $tenantUser = TenantUser::where('user_id', $user->id)
                        ->whereNull('deleted_at')
                        ->first();
                    $userData['tenant_id'] = $tenantUser ? $tenantUser->tenant_id : null;
                }
            } else {
                $userData['tenant_id'] = null;
            }

            return response()->json([
                'success' => true,
                'message' => 'Token válido.',
                'data' => [
                    'access_token' => $token,
                    'user' => $userData
                ]
            ], 200);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro ao validar o token.',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate a random password
     *
     * @return string
     */
    private function generateRandomPassword($length = 8)
    {
        // Generate a random password with at least one uppercase, one lowercase, one number, and one special character
        $uppercase = chr(rand(65, 90));
        $lowercase = chr(rand(97, 122));
        $number = (string)rand(0, 9);
        $special = ['@', '#', '$', '%', '&', '*', '!'][rand(0, 6)];

        // Generate remaining characters
        $remainingLength = $length - 4; // 8 characters total - 4 required characters
        $remainingChars = '';

        for ($i = 0; $i < $remainingLength; $i++) {
            $charType = rand(1, 3);
            switch ($charType) {
                case 1:
                    $remainingChars .= chr(rand(65, 90)); // Uppercase
                    break;
                case 2:
                    $remainingChars .= chr(rand(97, 122)); // Lowercase
                    break;
                case 3:
                    $remainingChars .= rand(0, 9); // Number
                    break;
            }
        }

        // Combine all characters and shuffle
        $password = $uppercase . $lowercase . $number . $special . $remainingChars;
        $password = str_shuffle($password);

        return $password;
    }

    /**
     * Send welcome email with login credentials
     *
     * @param User $user
     * @param string $password
     * @return void
     */
    private function sendWelcomeEmail($user, $password)
    {
        // Obter a API key do Sendgrid do arquivo .env
        $sendgridApiKey = env('MAIL_PASSWORD');
        $appUrl = env('APP_URL');

        // Construir a mensagem
        $subject = 'Bem-vindo à plataforma';
        $body = "Olá {$user->name},\n\n";
        $body .= "Bem-vindo à plataforma!\n\n";
        $body .= "Seus dados de acesso são:\n";
        $body .= "Login: {$user->identifier}\n";
        $body .= "Senha: {$password}\n\n";
        $body .= "Acesse a plataforma através do link: {$appUrl}\n\n";
        $body .= "Recomendamos que você altere sua senha após o primeiro acesso.\n\n";
        $body .= "Atenciosamente,\nEquipe de Suporte";

        // Criar um novo Email
        $email = new \SendGrid\Mail\Mail();
        $email->setFrom(env('MAIL_FROM_ADDRESS'), env('MAIL_FROM_NAME'));
        $email->setSubject($subject);
        $email->addTo($user->identifier, $user->name);
        $email->addContent("text/plain", $body);

        // Enviar o email usando o cliente SendGrid
        $sendgrid = new \SendGrid($sendgridApiKey);

        try {
            $response = $sendgrid->send($email);
            $statusCode = $response->statusCode();

            // Verificar se o email foi enviado com sucesso
            if ($statusCode < 200 || $statusCode >= 300) {
                Log::error('Erro na API do SendGrid. Código: ' . $statusCode . ', Corpo: ' . $response->body());
                throw new Exception('Erro ao enviar email via SendGrid. Código: ' . $statusCode);
            }

            Log::info("Email de boas-vindas enviado para: {$user->identifier}");
        } catch (Exception $e) {
            Log::error('Exceção ao enviar email via SendGrid: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Send welcome SMS with login credentials
     *
     * @param User $user
     * @param string $password
     * @return void
     */
    private function sendWelcomeSMS($user, $password)
    {
        // URL da plataforma
        $appUrl = env('APP_URL');

        // Formatação do número de telefone para formato E.164 (padrão internacional)
        $phone = $user->identifier;

        // Garantir que o número esteja no formato E.164 (código do país + número)
        if (!str_starts_with($phone, '+')) {
            // Remover caracteres não numéricos
            $phone = preg_replace('/[^0-9]/', '', $phone);

            // Adicionar o código do país (+258 para Moçambique)
            $phone = '+258' . $phone;
        }

        // Conteúdo da mensagem
        $message = "Bem-vindo à plataforma! Seus dados de acesso são - Login: {$user->identifier}, Senha: {$password}. Acesse: {$appUrl}";

        // Configuração do Twilio
        $twilioSid = env('TWILIO_SID');
        $twilioToken = env('TWILIO_AUTH_TOKEN');
        $twilioNumber = env('TWILIO_NUMBER');

        // Log para debug
        Log::info("Enviando SMS de boas-vindas para: {$phone}");

        try {
            // Instanciar o cliente Twilio
            $client = new Client($twilioSid, $twilioToken);

            // Enviar a mensagem
            $client->messages->create(
                $phone,
                [
                    'from' => $twilioNumber,
                    'body' => $message
                ]
            );

            Log::info("SMS enviado com sucesso para: {$phone}");
        } catch (Exception $e) {
            Log::error('Erro ao enviar SMS via Twilio: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Get the token array structure with user data
     *
     * @param string $token
     * @param array $userData
     * @return \Illuminate\Http\JsonResponse
     */
    protected function respondWithTokenAndUser($token, $userData)
    {
        return response()->json([
            'success' => true,
            'message' => 'Login efetuado com sucesso.',
            'data' => [
                'access_token' => $token,
                'token_type' => 'bearer',
                'expires_in' => auth('api')->factory()->getTTL() * 60,
                'user' => $userData
            ]
        ]);
    }

    /**
     * Respond with token
     *
     * @param string $token
     * @param string $message
     * @param bool $success
     * @return \Illuminate\Http\JsonResponse
     */
    protected function respondWithToken($token, $message = '', $success = true)
    {
        return response()->json([
            'success' => $success,
            'message' => $message,
            'data' => [
                'access_token' => $token,
                'token_type' => 'bearer',
                'expires_in' => auth('api')->factory()->getTTL() * 60
            ]
        ]);
    }

     /**
     * Enhanced user role lookup with better error handling
     */
    private function getUserPrimaryRole($user): ?string
    {
        try {
            if (!$user || !$user->role_id) {
                return null;
            }

            $role = Role::find($user->role_id);
            return $role?->name;
        } catch (\Exception $e) {
            Log::error('Error getting user role', [
                'user_id' => $user->id ?? 'unknown',
                'role_id' => $user->role_id ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}

<?php

namespace App\Http\Controllers\V1\Admin\Central;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AdminSettingsController extends Controller
{
    /**
     * Get all system settings
     */
    public function index(): JsonResponse
    {
        try {
            $settings = [
                'system' => $this->getSystemSettings(),
                'application' => $this->getApplicationSettings(),
                'performance' => $this->getPerformanceSettings(),
                'security' => $this->getSecuritySettings(),
                'email' => $this->getEmailSettings(),
                'storage' => $this->getStorageSettings(),
                'logging' => $this->getLoggingSettings(),
            ];

            return response()->json([
                'message' => 'Configurações do sistema recuperadas com sucesso',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao recuperar configurações do sistema: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao recuperar as configurações do sistema',
                'code' => 'SYSTEM_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Update all system settings
     */
    public function update(Request $request): JsonResponse
    {
        try {
            $validator = $this->getUpdateValidator($request->all());

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Falha na validação',
                    'errors' => $validator->errors()
                ], 422);
            }

            $settings = $validator->validated();
            $updatedSettings = [];

            // Process each category
            foreach ($settings as $category => $categorySettings) {
                if (is_array($categorySettings)) {
                    $updatedSettings[$category] = $this->updateCategorySettings($category, $categorySettings);
                }
            }

            // Clear relevant caches
            $this->clearRelevantCaches();

            return response()->json([
                'message' => 'Configurações do sistema atualizadas com sucesso',
                'data' => $updatedSettings
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao atualizar configurações: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao atualizar as configurações do sistema',
                'code' => 'SYSTEM_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Get system-specific settings
     */
    public function getSystemSettings(): JsonResponse
    {
        try {
            $settings = $this->getSystemSettingss();

            return response()->json([
                'message' => 'Configurações do sistema recuperadas com sucesso',
                'data' => $settings
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao recuperar configurações do sistema: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao recuperar as configurações do sistema',
                'code' => 'SYSTEM_SETTINGS_ERROR'
            ], 500);
        }
    }

    private function getSystemSettingss(): array
    {
        return [
            'maintenance_mode' => Cache::get('system_setting_system_maintenance_mode', false),
            'registration_enabled' => Cache::get('system_setting_system_registration_enabled', true),
            'email_verification_required' => Cache::get('system_setting_system_email_verification_required', true),
            'default_user_role' => Cache::get('system_setting_system_default_user_role', 'customer'),
            'session_lifetime' => Cache::get('system_setting_system_session_lifetime', 120),
            'max_file_upload_size' => Cache::get('system_setting_system_max_file_upload_size', 10),
            'cache_ttl' => Cache::get('system_setting_system_cache_ttl', 3600),
            'log_level' => Cache::get('system_setting_system_log_level', 'info'),
            'backup_enabled' => Cache::get('system_setting_system_backup_enabled', true),
            'backup_frequency' => Cache::get('system_setting_system_backup_frequency', 'daily'),
        ];
    }


    /**
     * Update system-specific settings
     */
    public function updateSystemSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'maintenance_mode' => 'boolean',
                'registration_enabled' => 'boolean',
                'email_verification_required' => 'boolean',
                'default_user_role' => 'string|in:admin,manager,user,customer',
                'session_lifetime' => 'integer|min:1|max:43200',
                'max_file_upload_size' => 'integer|min:1|max:2048',
                'cache_ttl' => 'integer|min:1|max:86400',
                'log_level' => 'string|in:emergency,alert,critical,error,warning,notice,info,debug',
                'backup_enabled' => 'boolean',
                'backup_frequency' => 'string|in:daily,weekly,monthly',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Falha na validação',
                    'errors' => $validator->errors()
                ], 422);
            }

            $settings = $validator->validated();
            $updatedSettings = $this->updateCategorySettings('system', $settings);

            return response()->json([
                'message' => 'Configurações do sistema atualizadas com sucesso',
                'data' => $updatedSettings
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao atualizar configurações do sistema: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao atualizar as configurações do sistema',
                'code' => 'SYSTEM_SETTINGS_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Clear application cache
     */
    public function clearCache(): JsonResponse
    {
        try {
            $results = [];

            // Clear different cache types
            $cacheTypes = [
                'config' => 'config:clear',
                'route' => 'route:clear',
                'view' => 'view:clear',
                'cache' => 'cache:clear',
                'compiled' => 'clear-compiled',
            ];

            foreach ($cacheTypes as $type => $command) {
                try {
                    Artisan::call($command);
                    $results[$type] = 'limpo';
                } catch (\Exception $e) {
                    $results[$type] = 'falhou: ' . $e->getMessage();
                }
            }

            Log::info('Cache limpo pelo administrador', ['results' => $results]);

            return response()->json([
                'message' => 'Limpeza de cache concluída',
                'data' => $results
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao limpar cache: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao limpar o cache',
                'code' => 'CACHE_CLEAR_ERROR'
            ], 500);
        }
    }

    /**
     * Optimize application performance
     */
    public function optimize(): JsonResponse
    {
        try {
            $results = [];

            // Optimization commands
            $optimizations = [
                'config_cache' => 'config:cache',
                'route_cache' => 'route:cache',
                'view_cache' => 'view:cache',
                'optimize' => 'optimize',
            ];

            foreach ($optimizations as $type => $command) {
                try {
                    Artisan::call($command);
                    $results[$type] = 'otimizado';
                } catch (\Exception $e) {
                    $results[$type] = 'falhou: ' . $e->getMessage();
                }
            }

            Log::info('Aplicação otimizada pelo administrador', ['results' => $results]);

            return response()->json([
                'message' => 'Otimização da aplicação concluída',
                'data' => $results
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao otimizar aplicação: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao otimizar a aplicação',
                'code' => 'OPTIMIZATION_ERROR'
            ], 500);
        }
    }

    /**
     * Get maintenance status
     */
    public function getMaintenanceStatus(): JsonResponse
    {
        try {
            $status = [
                'maintenance_mode' => app()->isDownForMaintenance(),
                'system_health' => $this->getSystemHealth(),
                'disk_usage' => $this->getDiskUsage(),
                'memory_usage' => $this->getMemoryUsage(),
                'database_status' => $this->getDatabaseStatus(),
                'cache_status' => $this->getCacheStatus(),
                'queue_status' => $this->getQueueStatus(),
                'last_backup' => $this->getLastBackupInfo(),
            ];

            return response()->json([
                'message' => 'Status de manutenção recuperado com sucesso',
                'data' => $status
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao recuperar status de manutenção: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao recuperar o status de manutenção',
                'code' => 'MAINTENANCE_STATUS_ERROR'
            ], 500);
        }
    }

    /**
     * Reset settings to defaults
     */
    public function resetToDefaults(Request $request, $category = null): JsonResponse
    {
        try {
            if ($category) {
                $this->resetCategoryToDefaults($category);
                $message = "Configurações de {$category} resetadas para padrão";
            } else {
                $this->resetAllToDefaults();
                $message = "Todas as configurações foram resetadas para padrão";
            }

            return response()->json([
                'message' => $message,
                'data' => true
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao resetar configurações: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao resetar configurações',
                'code' => 'RESET_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Export settings
     */
    public function exportSettings(): JsonResponse
    {
        try {
            $settings = [
                'exported_at' => now()->toISOString(),
                'version' => config('app.version', '1.0.0'),
                'settings' => [
                    'system' => $this->getSystemSettings(),
                    'application' => $this->getApplicationSettings(),
                    'performance' => $this->getPerformanceSettings(),
                    'security' => $this->getSecuritySettings(),
                    'email' => $this->getEmailSettings(),
                    'storage' => $this->getStorageSettings(),
                    'logging' => $this->getLoggingSettings(),
                ]
            ];

            $filename = 'settings-export-' . now()->format('Y-m-d-H-i-s') . '.json';
            $path = storage_path('app/exports/' . $filename);

            // Ensure directory exists
            if (!file_exists(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }

            file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT));

            return response()->download($path, $filename)->deleteFileAfterSend();

        } catch (\Exception $e) {
            Log::error('Erro ao exportar configurações: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao exportar configurações',
                'code' => 'EXPORT_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Import settings
     */
    public function importSettings(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'settings_file' => 'required|file|mimes:json|max:2048'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Arquivo inválido',
                    'errors' => $validator->errors()
                ], 422);
            }

            $file = $request->file('settings_file');
            $content = json_decode(file_get_contents($file->path()), true);

            if (!$content || !isset($content['settings'])) {
                return response()->json([
                    'message' => 'Formato de arquivo inválido',
                    'code' => 'INVALID_FILE_FORMAT'
                ], 422);
            }

            // Import settings
            foreach ($content['settings'] as $category => $categorySettings) {
                $this->updateCategorySettings($category, $categorySettings);
            }

            return response()->json([
                'message' => 'Configurações importadas com sucesso',
                'data' => true
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao importar configurações: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao importar configurações',
                'code' => 'IMPORT_SETTINGS_ERROR'
            ], 500);
        }
    }

    /**
     * Test email configuration
     */
    public function testEmail(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Email inválido',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Send test email
            Mail::raw('Este é um email de teste da configuração do sistema.', function ($message) use ($request) {
                $message->to($request->email)
                       ->subject('Teste de Configuração de Email');
            });

            return response()->json([
                'message' => 'Email de teste enviado com sucesso',
                'data' => true
            ]);

        } catch (\Exception $e) {
            Log::error('Erro ao enviar email de teste: ' . $e->getMessage());
            return response()->json([
                'message' => 'Falha ao enviar email de teste: ' . $e->getMessage(),
                'code' => 'EMAIL_TEST_ERROR'
            ], 500);
        }
    }

    // Private helper methods

    private function getUpdateValidator(array $data): \Illuminate\Validation\Validator
    {
        return Validator::make($data, [
            'system' => 'array',
            'system.maintenance_mode' => 'boolean',
            'system.registration_enabled' => 'boolean',
            'system.email_verification_required' => 'boolean',
            'system.default_user_role' => 'string|in:admin,manager,user,customer',
            'system.session_lifetime' => 'integer|min:1|max:43200',
            'system.max_file_upload_size' => 'integer|min:1|max:2048',
            'system.cache_ttl' => 'integer|min:1|max:86400',
            'system.log_level' => 'string|in:emergency,alert,critical,error,warning,notice,info,debug',
            'system.backup_enabled' => 'boolean',
            'system.backup_frequency' => 'string|in:daily,weekly,monthly',

            'application' => 'array',
            'application.app_name' => 'string|max:255',
            'application.app_url' => 'url',
            'application.app_timezone' => 'string|max:50',
            'application.app_locale' => 'string|max:10',
            'application.debug_mode' => 'boolean',

            'performance' => 'array',
            'performance.cache_driver' => 'string|in:file,redis,memcached,database',
            'performance.session_driver' => 'string|in:file,cookie,database,redis',
            'performance.queue_driver' => 'string|in:sync,database,redis,sqs',
            'performance.api_rate_limit' => 'integer|min:1|max:10000',
            'performance.pagination_limit' => 'integer|min:1|max:1000',

            'security' => 'array',
            'security.force_https' => 'boolean',
            'security.password_min_length' => 'integer|min:4|max:50',
            'security.password_requires_symbols' => 'boolean',
            'security.max_login_attempts' => 'integer|min:1|max:20',
            'security.lockout_duration' => 'integer|min:1|max:1440',
            'security.jwt_ttl' => 'integer|min:1|max:10080',

            'email' => 'array',
            'email.mail_driver' => 'string|in:smtp,sendmail,mailgun,ses',
            'email.mail_host' => 'string|max:255',
            'email.mail_port' => 'integer|min:1|max:65535',
            'email.mail_encryption' => 'string|in:tls,ssl',
            'email.mail_from_address' => 'email',
            'email.mail_from_name' => 'string|max:255',
        ]);
    }

    private function updateCategorySettings(string $category, array $settings): array
    {
        foreach ($settings as $key => $value) {
            $cacheKey = "system_setting_{$category}_{$key}";
            Cache::forever($cacheKey, $value);

            // Handle special settings
            $this->handleSpecialSetting($category, $key, $value);
        }

        return $this->getCategorySettings($category);
    }

    private function handleSpecialSetting(string $category, string $key, $value): void
    {
        switch ($category . '.' . $key) {
            case 'system.maintenance_mode':
                if ($value) {
                    Artisan::call('down', ['--message' => 'Sistema em manutenção']);
                } else {
                    Artisan::call('up');
                }
                break;

            case 'system.session_lifetime':
                Config::set('session.lifetime', $value);
                break;

            case 'application.app_name':
                Config::set('app.name', $value);
                break;

            case 'application.app_url':
                Config::set('app.url', $value);
                break;

            case 'application.app_timezone':
                Config::set('app.timezone', $value);
                break;

            case 'application.debug_mode':
                Config::set('app.debug', $value);
                break;
        }
    }

    private function getCategorySettings(string $category): array
    {
        switch ($category) {
            case 'system':
                return $this->getSystemSettings();
            case 'application':
                return $this->getApplicationSettings();
            case 'performance':
                return $this->getPerformanceSettings();
            case 'security':
                return $this->getSecuritySettings();
            case 'email':
                return $this->getEmailSettings();
            case 'storage':
                return $this->getStorageSettings();
            case 'logging':
                return $this->getLoggingSettings();
            default:
                return [];
        }
    }


    private function getApplicationSettings(): array
    {
        return [
            'app_name' => Cache::get('system_setting_application_app_name', config('app.name')),
            'app_url' => Cache::get('system_setting_application_app_url', config('app.url')),
            'app_timezone' => Cache::get('system_setting_application_app_timezone', config('app.timezone')),
            'app_locale' => Cache::get('system_setting_application_app_locale', config('app.locale')),
            'debug_mode' => Cache::get('system_setting_application_debug_mode', config('app.debug')),
            'environment' => config('app.env'),
            'version' => config('app.version', '1.0.0'),
        ];
    }

    private function getPerformanceSettings(): array
    {
        return [
            'cache_driver' => Cache::get('system_setting_performance_cache_driver', config('cache.default')),
            'session_driver' => Cache::get('system_setting_performance_session_driver', config('session.driver')),
            'queue_driver' => Cache::get('system_setting_performance_queue_driver', config('queue.default')),
            'api_rate_limit' => Cache::get('system_setting_performance_api_rate_limit', 60),
            'pagination_limit' => Cache::get('system_setting_performance_pagination_limit', 15),
        ];
    }

    private function getSecuritySettings(): array
    {
        return [
            'force_https' => Cache::get('system_setting_security_force_https', false),
            'password_min_length' => Cache::get('system_setting_security_password_min_length', 8),
            'password_requires_symbols' => Cache::get('system_setting_security_password_requires_symbols', true),
            'max_login_attempts' => Cache::get('system_setting_security_max_login_attempts', 5),
            'lockout_duration' => Cache::get('system_setting_security_lockout_duration', 15),
            'jwt_ttl' => Cache::get('system_setting_security_jwt_ttl', config('jwt.ttl', 60)),
        ];
    }

    private function getEmailSettings(): array
    {
        return [
            'mail_driver' => Cache::get('system_setting_email_mail_driver', config('mail.default')),
            'mail_host' => Cache::get('system_setting_email_mail_host', config('mail.mailers.smtp.host')),
            'mail_port' => Cache::get('system_setting_email_mail_port', config('mail.mailers.smtp.port')),
            'mail_encryption' => Cache::get('system_setting_email_mail_encryption', config('mail.mailers.smtp.encryption')),
            'mail_from_address' => Cache::get('system_setting_email_mail_from_address', config('mail.from.address')),
            'mail_from_name' => Cache::get('system_setting_email_mail_from_name', config('mail.from.name')),
        ];
    }

    private function getStorageSettings(): array
    {
        return [
            'filesystem_driver' => Cache::get('system_setting_storage_filesystem_driver', config('filesystems.default')),
            'max_upload_size' => ini_get('upload_max_filesize'),
            'allowed_file_types' => Cache::get('system_setting_storage_allowed_file_types', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx']),
        ];
    }

    private function getLoggingSettings(): array
    {
        return [
            'log_channel' => Cache::get('system_setting_logging_log_channel', config('logging.default')),
            'log_level' => Cache::get('system_setting_logging_log_level', config('logging.channels.single.level', 'debug')),
            'log_path' => storage_path('logs/laravel.log'),
        ];
    }

    private function getSystemHealth(): array
    {
        $uptime = $this->getSystemUptime();

        return [
            'status' => $this->determineHealthStatus(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'memory_limit' => ini_get('memory_limit'),
            'execution_time_limit' => ini_get('max_execution_time'),
            'uptime' => $uptime,
        ];
    }

    private function determineHealthStatus(): string
    {
        // Check various health indicators
        $checks = [
            $this->isDatabaseHealthy(),
            $this->isCacheHealthy(),
            $this->isStorageHealthy(),
        ];

        $healthyCount = count(array_filter($checks));
        $totalChecks = count($checks);

        if ($healthyCount === $totalChecks) {
            return 'healthy';
        } elseif ($healthyCount >= $totalChecks * 0.7) {
            return 'warning';
        } else {
            return 'critical';
        }
    }

    private function isDatabaseHealthy(): bool
    {
        try {
            DB::connection()->getPdo();
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function isCacheHealthy(): bool
    {
        try {
            Cache::put('health_check', 'ok', 60);
            return Cache::get('health_check') === 'ok';
        } catch (\Exception $e) {
            return false;
        }
    }

    private function isStorageHealthy(): bool
    {
        try {
            return Storage::disk('local')->exists('');
        } catch (\Exception $e) {
            return false;
        }
    }

    private function getDiskUsage(): array
    {
        $path = storage_path();
        $totalSpace = disk_total_space($path) ?: 0;
        $freeSpace = disk_free_space($path) ?: 0;
        $usedSpace = $totalSpace - $freeSpace;

        return [
            'total_space' => $totalSpace,
            'free_space' => $freeSpace,
            'used_space' => $usedSpace,
            'usage_percentage' => $totalSpace > 0 ? round(($usedSpace / $totalSpace) * 100, 2) : 0,
        ];
    }

    private function getMemoryUsage(): array
    {
        return [
            'current_usage' => memory_get_usage(true),
            'peak_usage' => memory_get_peak_usage(true),
            'memory_limit' => ini_get('memory_limit'),
        ];
    }

    private function getDatabaseStatus(): array
    {
        try {
            DB::connection()->getPdo();
            return ['status' => 'connected', 'driver' => config('database.default')];
        } catch (\Exception $e) {
            return ['status' => 'disconnected', 'error' => $e->getMessage()];
        }
    }

    private function getCacheStatus(): array
    {
        try {
            Cache::put('health_check', 'ok', 60);
            $result = Cache::get('health_check');
            return ['status' => $result === 'ok' ? 'working' : 'failed'];
        } catch (\Exception $e) {
            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    private function getQueueStatus(): array
    {
        try {
            // This is a simplified implementation
            // In a real scenario, you'd check actual queue status
            return ['status' => 'working', 'pending_jobs' => 0];
        } catch (\Exception $e) {
            return ['status' => 'failed', 'pending_jobs' => 0, 'error' => $e->getMessage()];
        }
    }

    private function getLastBackupInfo(): array
    {
        try {
            // Check for backup files in storage
            $backupPath = storage_path('app/backups');
            if (!file_exists($backupPath)) {
                return ['last_backup' => null, 'status' => 'no_backups'];
            }

            $files = glob($backupPath . '/*.sql');
            if (empty($files)) {
                return ['last_backup' => null, 'status' => 'no_backups'];
            }

            $latestFile = max($files);
            $lastBackup = Carbon::createFromTimestamp(filemtime($latestFile));

            return [
                'last_backup' => $lastBackup->toISOString(),
                'status' => 'completed'
            ];
        } catch (\Exception $e) {
            return ['last_backup' => null, 'status' => 'error'];
        }
    }

    private function getSystemUptime(): string
    {
        try {
            if (PHP_OS_FAMILY === 'Linux') {
                $uptime = file_get_contents('/proc/uptime');
                $uptimeSeconds = (int) floatval(explode(' ', $uptime)[0]);

                $days = floor($uptimeSeconds / 86400);
                $hours = floor(($uptimeSeconds % 86400) / 3600);
                $minutes = floor(($uptimeSeconds % 3600) / 60);

                return "{$days}d {$hours}h {$minutes}m";
            }

            return 'Não disponível';
        } catch (\Exception $e) {
            return 'Erro ao calcular';
        }
    }

    private function clearRelevantCaches(): void
    {
        try {
            Cache::forget('system_settings');
            Artisan::call('config:clear');
        } catch (\Exception $e) {
            Log::warning('Falha ao limpar caches relevantes: ' . $e->getMessage());
        }
    }

    private function resetCategoryToDefaults(string $category): void
    {
        $defaults = $this->getDefaultSettings()[$category] ?? [];

        foreach ($defaults as $key => $value) {
            $cacheKey = "system_setting_{$category}_{$key}";
            Cache::forever($cacheKey, $value);
        }

        $this->clearRelevantCaches();
    }

    private function resetAllToDefaults(): void
    {
        $defaults = $this->getDefaultSettings();

        foreach ($defaults as $category => $settings) {
            $this->resetCategoryToDefaults($category);
        }
    }

    private function getDefaultSettings(): array
    {
        return [
            'system' => [
                'maintenance_mode' => false,
                'registration_enabled' => true,
                'email_verification_required' => true,
                'default_user_role' => 'customer',
                'session_lifetime' => 120,
                'max_file_upload_size' => 10,
                'cache_ttl' => 3600,
                'log_level' => 'info',
                'backup_enabled' => true,
                'backup_frequency' => 'daily',
            ],
            'application' => [
                'app_name' => 'Laravel Application',
                'app_url' => 'http://localhost',
                'app_timezone' => 'UTC',
                'app_locale' => 'pt',
                'debug_mode' => false,
            ],
            'performance' => [
                'cache_driver' => 'file',
                'session_driver' => 'file',
                'queue_driver' => 'sync',
                'api_rate_limit' => 60,
                'pagination_limit' => 15,
            ],
            'security' => [
                'force_https' => false,
                'password_min_length' => 8,
                'password_requires_symbols' => true,
                'max_login_attempts' => 5,
                'lockout_duration' => 15,
                'jwt_ttl' => 60,
            ],
            'email' => [
                'mail_driver' => 'smtp',
                'mail_host' => 'localhost',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_from_address' => 'noreply@localhost',
                'mail_from_name' => 'Laravel Application',
            ],
            'storage' => [
                'filesystem_driver' => 'local',
                'allowed_file_types' => ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'],
            ],
            'logging' => [
                'log_channel' => 'single',
                'log_level' => 'debug',
            ],
        ];
    }
}
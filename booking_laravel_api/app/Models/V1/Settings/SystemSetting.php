<?php

namespace App\Models\V1\Settings;

use App\Models\V1\User\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'category',
        'key',
        'value',
        'type',
        'description',
        'is_encrypted',
        'last_modified_at',
        'last_modified_by'
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
        'last_modified_at' => 'datetime'
    ];

    /**
     * Relacionamento com o usuário que modificou
     */
    public function lastModifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_modified_by');
    }

    /**
     * Accessor para value - descriptografa se necessário
     */
    public function getValueAttribute($value)
    {
        if ($this->is_encrypted && $value) {
            try {
                return Crypt::decryptString($value);
            } catch (\Exception $e) {
                return $value; // Retorna valor original se falhar
            }
        }

        // Converte baseado no tipo
        return $this->castValue($value, $this->type);
    }

    /**
     * Mutator para value - criptografa se necessário
     */
    public function setValueAttribute($value)
    {
        // Converte para string se necessário
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
            $this->attributes['type'] = 'json';
        }

        // Criptografa se necessário
        if ($this->is_encrypted) {
            $value = Crypt::encryptString($value);
        }

        $this->attributes['value'] = $value;
    }

    /**
     * Converte valor baseado no tipo
     */
    private function castValue($value, $type)
    {
        switch ($type) {
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'integer':
                return (int) $value;
            case 'float':
                return (float) $value;
            case 'json':
            case 'array':
                return json_decode($value, true);
            default:
                return $value;
        }
    }

    /**
     * Métodos estáticos para facilitar o uso
     */

    /**
     * Busca uma configuração específica
     */
    public static function getSetting(string $category, string $key, $default = null)
    {
        $cacheKey = "system_setting_{$category}_{$key}";

        return Cache::remember($cacheKey, 3600, function () use ($category, $key, $default) {
            $setting = self::where('category', $category)
                          ->where('key', $key)
                          ->first();

            return $setting ? $setting->value : $default;
        });
    }

    /**
     * Define uma configuração
     */
    public static function setSetting(string $category, string $key, $value, array $options = [])
    {
        $data = array_merge([
            'value' => $value,
            'last_modified_at' => now(),
            'last_modified_by' => auth()->id()
        ], $options);

        $setting = self::updateOrCreate(
            ['category' => $category, 'key' => $key],
            $data
        );

        // Limpa cache
        $cacheKey = "system_setting_{$category}_{$key}";
        Cache::forget($cacheKey);

        return $setting;
    }

    /**
     * Busca todas as configurações de uma categoria
     */
    public static function getCategorySettings(string $category): array
    {
        $cacheKey = "system_settings_category_{$category}";

        return Cache::remember($cacheKey, 3600, function () use ($category) {
            $settings = self::where('category', $category)->get();

            $result = [];
            foreach ($settings as $setting) {
                $result[$setting->key] = $setting->value;
            }

            return $result;
        });
    }

    /**
     * Define múltiplas configurações de uma categoria
     */
    public static function setCategorySettings(string $category, array $settings)
    {
        foreach ($settings as $key => $value) {
            self::setSetting($category, $key, $value);
        }

        // Limpa cache da categoria
        $cacheKey = "system_settings_category_{$category}";
        Cache::forget($cacheKey);
    }

    /**
     * Busca todas as configurações organizadas por categoria
     */
    public static function getAllSettings(): array
    {
        $cacheKey = "all_system_settings";

        return Cache::remember($cacheKey, 3600, function () {
            $settings = self::all();

            $result = [];
            foreach ($settings as $setting) {
                $result[$setting->category][$setting->key] = $setting->value;
            }

            return $result;
        });
    }

    /**
     * Limpa todos os caches de configurações
     */
    public static function clearAllCaches()
    {
        $categories = ['system', 'application', 'performance', 'security', 'email', 'storage', 'logging'];

        foreach ($categories as $category) {
            Cache::forget("system_settings_category_{$category}");

            // Tenta limpar configurações individuais conhecidas
            $keys = self::where('category', $category)->pluck('key');
            foreach ($keys as $key) {
                Cache::forget("system_setting_{$category}_{$key}");
            }
        }

        Cache::forget("all_system_settings");
    }

    /**
     * Reseta configurações para padrão
     */
    public static function resetToDefaults(string $category = null)
    {
        $defaults = self::getDefaultSettings();

        if ($category) {
            if (isset($defaults[$category])) {
                self::setCategorySettings($category, $defaults[$category]);
            }
        } else {
            foreach ($defaults as $cat => $settings) {
                self::setCategorySettings($cat, $settings);
            }
        }
    }

    /**
     * Configurações padrão
     */
    private static function getDefaultSettings(): array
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

    /**
     * Boot method para eventos do modelo
     */
    protected static function boot()
    {
        parent::boot();

        // Limpa cache quando uma configuração é salva ou deletada
        static::saved(function ($setting) {
            $setting->clearRelatedCaches();
        });

        static::deleted(function ($setting) {
            $setting->clearRelatedCaches();
        });
    }

    /**
     * Limpa caches relacionados a esta configuração
     */
    private function clearRelatedCaches()
    {
        Cache::forget("system_setting_{$this->category}_{$this->key}");
        Cache::forget("system_settings_category_{$this->category}");
        Cache::forget("all_system_settings");
    }
}

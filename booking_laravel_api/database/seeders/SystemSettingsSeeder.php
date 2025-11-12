<?php

namespace Database\Seeders;

use App\Models\V1\Settings\SystemSetting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SystemSettingsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Limpa a tabela antes de popular
        DB::table('system_settings')->truncate();

        $settings = $this->getDefaultSettings();

        foreach ($settings as $category => $categorySettings) {
            foreach ($categorySettings as $key => $config) {
                SystemSetting::create([
                    'category' => $category,
                    'key' => $key,
                    'value' => $config['value'],
                    'type' => $config['type'],
                    'description' => $config['description'],
                    'is_encrypted' => $config['is_encrypted'] ?? false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->command->info('Configurações do sistema criadas com sucesso!');
    }

    /**
     * Configurações padrão do sistema
     */
    private function getDefaultSettings(): array
    {
        return [
            'system' => [
                'maintenance_mode' => [
                    'value' => false,
                    'type' => 'boolean',
                    'description' => 'Ativa ou desativa o modo de manutenção do sistema'
                ],
                'registration_enabled' => [
                    'value' => true,
                    'type' => 'boolean',
                    'description' => 'Permite que novos usuários se registrem no sistema'
                ],
                'email_verification_required' => [
                    'value' => true,
                    'type' => 'boolean',
                    'description' => 'Exige verificação de email para novos registros'
                ],
                'default_user_role' => [
                    'value' => 'customer',
                    'type' => 'string',
                    'description' => 'Função padrão atribuída a novos usuários'
                ],
                'session_lifetime' => [
                    'value' => 120,
                    'type' => 'integer',
                    'description' => 'Duração da sessão do usuário em minutos'
                ],
                'max_file_upload_size' => [
                    'value' => 10,
                    'type' => 'integer',
                    'description' => 'Tamanho máximo para upload de arquivos em MB'
                ],
                'cache_ttl' => [
                    'value' => 3600,
                    'type' => 'integer',
                    'description' => 'Tempo de vida padrão do cache em segundos'
                ],
                'log_level' => [
                    'value' => 'info',
                    'type' => 'string',
                    'description' => 'Nível de log do sistema (debug, info, warning, error)'
                ],
                'backup_enabled' => [
                    'value' => true,
                    'type' => 'boolean',
                    'description' => 'Habilita backups automáticos do sistema'
                ],
                'backup_frequency' => [
                    'value' => 'daily',
                    'type' => 'string',
                    'description' => 'Frequência dos backups automáticos (daily, weekly, monthly)'
                ],
            ],

            'application' => [
                'app_name' => [
                    'value' => config('app.name', 'Laravel Application'),
                    'type' => 'string',
                    'description' => 'Nome da aplicação exibido na interface'
                ],
                'app_url' => [
                    'value' => config('app.url', 'http://localhost'),
                    'type' => 'string',
                    'description' => 'URL base da aplicação'
                ],
                'app_timezone' => [
                    'value' => config('app.timezone', 'UTC'),
                    'type' => 'string',
                    'description' => 'Timezone padrão da aplicação'
                ],
                'app_locale' => [
                    'value' => config('app.locale', 'pt'),
                    'type' => 'string',
                    'description' => 'Idioma padrão da aplicação'
                ],
                'debug_mode' => [
                    'value' => config('app.debug', false),
                    'type' => 'boolean',
                    'description' => 'Modo de debug da aplicação (apenas para desenvolvimento)'
                ],
                'environment' => [
                    'value' => config('app.env', 'production'),
                    'type' => 'string',
                    'description' => 'Ambiente da aplicação (local, staging, production)'
                ],
                'version' => [
                    'value' => config('app.version', '1.0.0'),
                    'type' => 'string',
                    'description' => 'Versão atual da aplicação'
                ],
            ],

            'performance' => [
                'cache_driver' => [
                    'value' => config('cache.default', 'file'),
                    'type' => 'string',
                    'description' => 'Driver de cache utilizado (file, redis, memcached)'
                ],
                'session_driver' => [
                    'value' => config('session.driver', 'file'),
                    'type' => 'string',
                    'description' => 'Driver de sessão utilizado (file, cookie, database, redis)'
                ],
                'queue_driver' => [
                    'value' => config('queue.default', 'sync'),
                    'type' => 'string',
                    'description' => 'Driver de fila para jobs assíncronos'
                ],
                'api_rate_limit' => [
                    'value' => 60,
                    'type' => 'integer',
                    'description' => 'Limite de requisições por minuto para API'
                ],
                'pagination_limit' => [
                    'value' => 15,
                    'type' => 'integer',
                    'description' => 'Número padrão de itens por página'
                ],
            ],

            'security' => [
                'force_https' => [
                    'value' => false,
                    'type' => 'boolean',
                    'description' => 'Força redirecionamento para HTTPS'
                ],
                'password_min_length' => [
                    'value' => 8,
                    'type' => 'integer',
                    'description' => 'Comprimento mínimo para senhas de usuário'
                ],
                'password_requires_symbols' => [
                    'value' => true,
                    'type' => 'boolean',
                    'description' => 'Exige símbolos especiais nas senhas'
                ],
                'max_login_attempts' => [
                    'value' => 5,
                    'type' => 'integer',
                    'description' => 'Número máximo de tentativas de login antes do bloqueio'
                ],
                'lockout_duration' => [
                    'value' => 15,
                    'type' => 'integer',
                    'description' => 'Duração do bloqueio em minutos após exceder tentativas'
                ],
                'jwt_ttl' => [
                    'value' => 60,
                    'type' => 'integer',
                    'description' => 'Tempo de vida do token JWT em minutos'
                ],
            ],

            'email' => [
                'mail_driver' => [
                    'value' => config('mail.default', 'smtp'),
                    'type' => 'string',
                    'description' => 'Driver de email utilizado (smtp, sendmail, mailgun, ses)'
                ],
                'mail_host' => [
                    'value' => config('mail.mailers.smtp.host', 'localhost'),
                    'type' => 'string',
                    'description' => 'Servidor SMTP para envio de emails'
                ],
                'mail_port' => [
                    'value' => config('mail.mailers.smtp.port', 587),
                    'type' => 'integer',
                    'description' => 'Porta do servidor SMTP'
                ],
                'mail_encryption' => [
                    'value' => config('mail.mailers.smtp.encryption', 'tls'),
                    'type' => 'string',
                    'description' => 'Tipo de criptografia para emails (tls, ssl)'
                ],
                'mail_from_address' => [
                    'value' => config('mail.from.address', 'noreply@localhost'),
                    'type' => 'string',
                    'description' => 'Endereço de email remetente padrão'
                ],
                'mail_from_name' => [
                    'value' => config('mail.from.name', 'Laravel Application'),
                    'type' => 'string',
                    'description' => 'Nome do remetente padrão para emails'
                ],
            ],

            'storage' => [
                'filesystem_driver' => [
                    'value' => config('filesystems.default', 'local'),
                    'type' => 'string',
                    'description' => 'Driver de armazenamento de arquivos (local, s3, gcs)'
                ],
                'max_upload_size' => [
                    'value' => ini_get('upload_max_filesize'),
                    'type' => 'string',
                    'description' => 'Tamanho máximo de upload definido pelo servidor'
                ],
                'allowed_file_types' => [
                    'value' => json_encode(['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx']),
                    'type' => 'json',
                    'description' => 'Tipos de arquivo permitidos para upload'
                ],
            ],

            'logging' => [
                'log_channel' => [
                    'value' => config('logging.default', 'single'),
                    'type' => 'string',
                    'description' => 'Canal de log utilizado (single, daily, syslog)'
                ],
                'log_level' => [
                    'value' => config('logging.channels.single.level', 'debug'),
                    'type' => 'string',
                    'description' => 'Nível mínimo de log a ser registrado'
                ],
                'log_path' => [
                    'value' => storage_path('logs/laravel.log'),
                    'type' => 'string',
                    'description' => 'Caminho do arquivo de log principal'
                ],
            ],
        ];
    }
}
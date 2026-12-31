<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Users\CreateDeveloperUserAction;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateDeveloperUserCommand extends Command
{
    protected $signature = 'iziprime:create-developer
        {--name= : Nombre completo del super usuario Developer}
        {--email= : Correo electrónico del Developer}
        {--password= : Contraseña (mínimo 8 caracteres)}';

    protected $description = 'Crea el único super usuario con rol Developer para IZIPrime (proceso inicial de una sola vez).';

    public function handle(CreateDeveloperUserAction $action): int
    {
        $existing = User::query()
            ->where('role', UserRole::Developer->value)
            ->first();

        if ($existing instanceof User) {
            $this->error("Ya existe un usuario con rol Developer ({$existing->email}). Solo puede existir 1 usuario Developer en el sistema.");

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: $this->ask('Nombre completo del Developer', 'Developer IZIPrime'));
        $email = (string) ($this->option('email') ?: $this->ask('Correo electrónico del Developer'));

        $password = (string) ($this->option('password') ?? '');
        if ($password === '') {
            $password = (string) $this->secret('Contraseña (mínimo 8 caracteres)');
            $confirmation = (string) $this->secret('Confirmar contraseña');

            if ($password !== $confirmation) {
                $this->error('Las contraseñas no coinciden.');

                return self::FAILURE;
            }
        }

        try {
            $developer = $action->execute([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Super usuario Developer creado correctamente.');
        $this->line("  Nombre: {$developer->name}");
        $this->line("  Correo: {$developer->email}");
        $this->line('  Rol:    Developer (único en el sistema)');
        $this->line('  Acceso: ' . url('/backoffice/login'));

        return self::SUCCESS;
    }
}

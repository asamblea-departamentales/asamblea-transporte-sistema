<?php

namespace App\Filament\Pages\Auth;

use App\Domain\Solicitudes\Services\LdapAuthenticator;
use App\Models\User;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    public function form(Form $form): Form
    {
        return $form
            ->schema([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getRememberFormComponent(),
            ])
            ->statePath('data');
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Nombre de Usuario')
            ->required()
            ->autocomplete()
            ->autofocus()
            ->extraInputAttributes(['tabindex' => 1])
            ->placeholder('nombre de usuario')
            ->prefixIcon('heroicon-o-user')
            ->maxLength(255);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('Contrasena')
            ->hint(filament()->hasPasswordReset() ? new HtmlString(Blade::render('<x-filament::link :href="filament()->getRequestPasswordResetUrl()" tabindex="3" class="text-sm font-medium text-primary-600 hover:text-primary-500"> Olvidaste tu contrasena? </x-filament::link>')) : null)
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required()
            ->extraInputAttributes(['tabindex' => 2])
            ->placeholder('Ingresa tu contrasena')
            ->prefixIcon('heroicon-o-lock-closed')
            ->maxLength(255);
    }

    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()
            ->label('Recordarme');
    }

    public function getTitle(): string
    {
        return 'Acceso al Sistema - Asamblea Legislativa';
    }

    public function getHeading(): string
    {
        return 'Bienvenido';
    }

    public function getSubHeading(): string
    {
        return 'Sistema de Gestion de Transporte Institucional';
    }

    protected function getFormActions(): array
    {
        return [
            $this->getAuthenticateFormAction()
                ->label('Iniciar Sesion')
                ->color('primary'),
        ];
    }

    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();
        $username = LdapAuthenticator::normalizeUsername((string) $data['username']);
        $password = (string) $data['password'];

        $user = User::where('username', $username)->first();
        $authenticatedViaLdap = false;

        if (! $user) {
            if ($this->attemptLdapAndCreateUser($username, $password)) {
                $user = User::where('username', $username)->first();
                $authenticatedViaLdap = $user !== null;
            }
        }

        if (! $user) {
            $this->throwFailureValidationException();
        }

        if ($user->isSuperAdmin()) {
            if (! $user->password || ! Hash::check($password, $user->password)) {
                $this->throwFailureValidationException();
            }
        } elseif (config('ldap.enabled')) {
            if (! $authenticatedViaLdap) {
                $ldapAuth = app(LdapAuthenticator::class);

                if (! $ldapAuth->authenticate($username, $password)) {
                    $this->throwFailureValidationException();
                }
            }
        } else {
            if (! $user->password || ! Hash::check($password, $user->password)) {
                $this->throwFailureValidationException();
            }
        }

        if (! $user->canAccessPanel(filament()->getCurrentPanel())) {
            $message = ! $user->activo
                ? 'Tu cuenta está desactivada. Contacta al administrador.'
                : 'No tienes permisos para acceder al panel administrativo.';

            throw ValidationException::withMessages([
                'data.username' => $message,
            ]);
        }

        Auth::login($user, $data['remember'] ?? false);
        session()->regenerate();

        return app(LoginResponse::class);
    }

    protected function attemptLdapAndCreateUser(string $username, string $password): bool
    {
        if (! config('ldap.enabled')) {
            return false;
        }

        $ldapAuth = app(LdapAuthenticator::class);

        if (! $ldapAuth->authenticate($username, $password)) {
            return false;
        }

        $ldapUser = $ldapAuth->findUser($username);

        if (! $ldapUser) {
            return false;
        }

        if (User::where('email', $ldapUser['email'])->exists()) {
            Log::warning('LDAP colision de correo al auto-crear usuario desde panel', [
                'username' => $username,
                'email' => $ldapUser['email'],
            ]);

            return false;
        }

        try {
            $user = User::create([
                'username' => $username,
                'name' => $ldapUser['name'],
                'email' => $ldapUser['email'],
                'password' => Hash::make(Str::random(32)),
                'activo' => true,
            ]);
        } catch (QueryException $e) {
            Log::error('LDAP error al guardar usuario auto-creado desde panel', [
                'username' => $username,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $user->assignRole('solicitante');

        return true;
    }

    protected function getCredentialsFromFormData(array $data): array
    {
        return [
            'username' => $data['username'],
            'password' => $data['password'],
        ];
    }

    protected function hasFullWidthFormActions(): bool
    {
        return true;
    }
}

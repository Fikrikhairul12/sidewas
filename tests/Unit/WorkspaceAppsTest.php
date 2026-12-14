<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WorkspaceAppsTest extends TestCase
{
    public function test_workspace_apps_uses_the_monev_login_url_for_authorized_users(): void
    {
        config([
            'services.monev_sbd.login_url' => 'http://localhost:8000/login',
            'services.monev_sbd.sso_start' => 'http://localhost:8000/auth/sidewas',
            'services.monev_sbd.sso_callback' => 'http://localhost:8000/auth/sidewas/callback',
            'services.monev_sbd.sso_secret' => null,
        ]);

        $request = Request::create('/workspace/apps');
        $request->setUserResolver(fn () => new class extends User
        {
            public function canManageMonevSnpToken(): bool
            {
                return true;
            }
        });

        $action = Route::getRoutes()->getByName('workspace.apps')->getAction('uses');
        $view = $action($request);

        $this->assertSame('workspace-apps', $view->name());
        $this->assertSame('http://localhost:8000/login', $view->getData()['monevLoginUrl']);

        config(['services.monev_sbd.sso_secret' => 'test-sso-secret']);
        $this->assertSame('http://localhost:8000/auth/sidewas?sidewas_host=localhost', $action($request)->getData()['monevLoginUrl']);
        $request->headers->set('host', '127.0.0.1:8001');
        $this->assertSame('http://localhost:8000/auth/sidewas', $action($request)->getData()['monevLoginUrl']);
    }

    public function test_workspace_apps_denies_users_without_monev_access(): void
    {
        $request = Request::create('/workspace/apps');
        $request->setUserResolver(fn () => new User);

        $this->expectException(HttpException::class);
        $this->expectExceptionCode(0);

        try {
            $action = Route::getRoutes()->getByName('workspace.apps')->getAction('uses');
            $action($request);
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());

            throw $exception;
        }
    }
}

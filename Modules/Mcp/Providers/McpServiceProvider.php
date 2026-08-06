<?php

namespace Modules\Mcp\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Mcp\Http\Middleware\McpAuthenticate;

class McpServiceProvider extends ServiceProvider
{
    protected $moduleNameLower = 'mcp';

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->registerMigrations();
        $this->registerMiddleware();
        $this->registerMcpRoute();
        $this->registerSettingsRoutes();
        $this->registerHooks();
    }

    public function register()
    {
        //
    }

    protected function modulePath($relative = '')
    {
        // Computed from this file's own location rather than the
        // module_path() helper: its (name, subpath) signature isn't
        // consistent across nwidart/laravel-modules versions, and silently
        // dropping the subpath makes require() target a directory instead
        // of a file.
        return dirname(__DIR__).($relative !== '' ? '/'.ltrim($relative, '/') : '');
    }

    protected function registerConfig()
    {
        $this->mergeConfigFrom(
            $this->modulePath('Config/config.php'), $this->moduleNameLower
        );
    }

    protected function registerViews()
    {
        $this->loadViewsFrom($this->modulePath('Resources/views'), $this->moduleNameLower);
    }

    protected function registerMigrations()
    {
        $this->loadMigrationsFrom($this->modulePath('Database/Migrations'));
    }

    protected function registerMiddleware()
    {
        $this->app['router']->aliasMiddleware('mcp.auth', McpAuthenticate::class);
    }

    /**
     * Registered outside the module's default "web" route stack: the MCP
     * endpoint is a stateless JSON-RPC API authenticated by bearer token, so
     * it must not go through session/CSRF middleware. FreeScout's "open"
     * middleware group (no session, no CSRF - used for other webhook-style
     * endpoints) is the right fit.
     */
    protected function registerMcpRoute()
    {
        Route::group(['middleware' => ['open', 'mcp.auth']], function () {
            Route::post('mcp', ['uses' => 'Modules\Mcp\Http\Controllers\McpController@handle'])->name('mcp.handle');
        });
    }

    protected function registerSettingsRoutes()
    {
        Route::group(['middleware' => ['web', 'auth', 'roles'], 'roles' => ['admin']], function () {
            Route::get('mcp-settings', ['uses' => 'Modules\Mcp\Http\Controllers\McpSettingsController@index'])->name('mcp.settings.index');
            Route::post('mcp-settings/tokens', ['uses' => 'Modules\Mcp\Http\Controllers\McpSettingsController@store'])->name('mcp.settings.tokens.store');
            Route::delete('mcp-settings/tokens/{id}', ['uses' => 'Modules\Mcp\Http\Controllers\McpSettingsController@destroy'])->name('mcp.settings.tokens.destroy');
        });
    }

    protected function registerHooks()
    {
        if (!class_exists('\Eventy')) {
            return;
        }

        \Eventy::addAction('menu.manage.append', function () {
            echo '<li><a href="'.route('mcp.settings.index').'"><i class="glyphicon glyphicon-link"></i> '.__('MCP Server').'</a></li>';
        });
    }
}

<?php

namespace Modules\Mcp\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Mcp\Http\Middleware\McpAuthenticate;

class McpServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Mcp';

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

    protected function registerConfig()
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    protected function registerViews()
    {
        $sourcePath = module_path($this->moduleName, 'Resources/views');
        $this->loadViewsFrom($sourcePath, $this->moduleNameLower);
    }

    protected function registerMigrations()
    {
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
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

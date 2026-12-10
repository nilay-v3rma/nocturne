<?php
/**
 * Plugin bootstrap.
 *
 * @package Nocturne\Core
 */

declare( strict_types=1 );

namespace Nocturne\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Starts every feature module.
 */
final class Plugin {

	/**
	 * Feature modules, in load order.
	 *
	 * @var array<class-string<Module>>
	 */
	private const MODULES = array(
		Content\ContentTypes::class,
		Content\Fields::class,
		Content\PublishGuard::class,
		Content\Archives::class,
		Blocks\Blocks::class,
		Seo\Seo::class,
		Registration\Form::class,
		Registration\FormHandler::class,
		Registration\Confirmation::class,
		Registration\Admin::class,
		Crm\Dispatcher::class,
		Crm\SettingsPage::class,
		Privacy\Privacy::class,
		Admin\EditorPanels::class,
		Admin\ListTables::class,
		Admin\Menu::class,
		Security\VersionDisclosure::class,
		Security\Hardening::class,
		Security\Headers::class,
		Security\LoginProtection::class,
		Security\TwoFactor::class,
		Security\AuditTrail::class,
		Security\Health::class,
		Upgrade::class,
	);

	/**
	 * Start all modules.
	 */
	public static function boot(): void {
		foreach ( self::MODULES as $module ) {
			( new $module() )->register();
		}
	}
}

<?php
/**
 * Loads the library's classes on first use: Logillo\Marketplace\X is src/X.php.
 * A plugin bundles a copy of src/ and registers the same mapping.
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Logillo\\Marketplace\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = __DIR__ . '/src/' . substr( $class, strlen( $prefix ) ) . '.php';
			if ( is_file( $file ) ) {
				require $file;
			}
		}
	}
);

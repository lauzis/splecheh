<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Download MCP server" on the Help page: a zip of the plugin's mcp/ folder (without
 * node_modules), a README with this site's setup commands, and a config template
 * with this site's address. The password field is left empty: an Application
 * Password is never put into a download.
 */
class Splecheh_McpDownload {

	const ACTION = 'splecheh_download_mcp';

	/** Files of mcp/ that go into the zip. */
	const FILES = [ 'server.js', 'package.json', 'package-lock.json' ];

	public static function url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	/** File name of the config for this site, e.g. "example.com.json". */
	public static function config_name(): string {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return sanitize_file_name( $host !== '' ? $host : 'site' ) . '.json';
	}

	/** admin-post handler: sends the zip. */
	public static function handle(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to download the MCP server.', 'splecheh' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$zip_path = self::build();
		if ( is_wp_error( $zip_path ) ) {
			wp_die( esc_html( $zip_path->get_error_message() ), 500 );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="splecheh-mcp-' . SPLECHEH_VERSION . '.zip"' );
		header( 'Content-Length: ' . filesize( $zip_path ) );
		readfile( $zip_path );
		wp_delete_file( $zip_path );
		exit;
	}

	/**
	 * Builds the zip in a temporary file and returns its path.
	 *
	 * @return string|WP_Error
	 */
	public static function build() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'splecheh_no_zip', __( 'The PHP zip extension is not installed on this server, so the MCP server cannot be packed. Copy the mcp/ folder of the plugin instead.', 'splecheh' ) );
		}

		$path = wp_tempnam( 'splecheh-mcp.zip' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'splecheh_zip_failed', __( 'Could not create the zip file.', 'splecheh' ) );
		}

		foreach ( self::FILES as $file ) {
			$source = SPLECHEH_DIR . 'mcp/' . $file;
			if ( ! is_readable( $source ) ) {
				$zip->close();
				wp_delete_file( $path );
				/* translators: %s: file name */
				return new WP_Error( 'splecheh_zip_failed', sprintf( __( 'mcp/%s is missing from the plugin.', 'splecheh' ), $file ) );
			}
			$zip->addFile( $source, 'splecheh-mcp/' . $file );
		}
		$zip->addFromString( 'splecheh-mcp/README.md', self::readme() );
		$zip->addFromString( 'splecheh-mcp/' . self::config_name() . '.example', self::config_template() );
		$zip->close();

		return $path;
	}

	/** The config file, with this site's address and the login left to fill in. */
	public static function config_template(): string {
		return (string) wp_json_encode(
			[
				'url'      => home_url(),
				'username' => '',
				'password' => '',
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n";
	}

	/** Setup steps with this site's address and file names filled in. */
	public static function readme(): string {
		$site    = home_url();
		$config  = self::config_name();
		$help    = admin_url( 'admin.php?page=splecheh-help#rest-api-and-mcp' );
		$version = SPLECHEH_VERSION;

		return <<<MD
# Splecheh MCP server

Lets an AI agent (Claude Code, Claude Desktop or any other MCP client) use Splecheh on
{$site}: list posts with issues, read them, run the checks, fix or ignore issues, edit
the Ignore and Auto-Apply lists, and do the Interpunction Check itself.

Downloaded from Splecheh {$version}. The full guide, including which user and role to
use, is on the site's Splecheh Help page: {$help}

## Setup

1. On the site, create a user for the agent with the **Editor** role, and under
   **Application Passwords** in its profile add one. Copy it: it is shown once.

2. Install the dependencies (Node 18 or newer), from this folder:

   ```bash
   npm install
   ```

3. Fill in the config and put it where only you can read it:

   ```bash
   mkdir -p ~/.config/splecheh-mcp
   cp {$config}.example ~/.config/splecheh-mcp/{$config}
   chmod 600 ~/.config/splecheh-mcp/{$config}
   ```

   Then edit `~/.config/splecheh-mcp/{$config}`: `username` is the user's login,
   `password` the Application Password. Keep it out of git.

4. Register the server with the client. For Claude Code, from this folder:

   ```bash
   claude mcp add splecheh -e SPLECHEH_CONFIG=~/.config/splecheh-mcp/{$config} -- node "\$(pwd)/server.js"
   ```

   Other clients: command `node`, argument the full path to `server.js`, environment
   variable `SPLECHEH_CONFIG` as above.

5. Ask the agent for the Splecheh status. `HTTP 401`: wrong username or password.
   `HTTP 403`: the user's role may not do that.

After the plugin is updated, download the server again, run `npm install`, and restart
it in the client (Claude Code: `/mcp`, then reconnect).

MD;
	}
}

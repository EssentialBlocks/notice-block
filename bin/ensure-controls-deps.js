#!/usr/bin/env node
/**
 * Installs the `controls` submodule's own dependencies when they are missing.
 *
 * `npm run build:controls` runs wp-scripts from `controls/node_modules`, which
 * `npm ci` in the plugin root does not create, so the build used to stop with
 * "wp-scripts: No such file or directory" on a fresh clone.
 */

const { existsSync } = require("fs");
const { execSync } = require("child_process");
const { join } = require("path");

const { root } = require("./ensure-submodules");

const controlsDir = join(root, "controls");

if (!existsSync(join(controlsDir, "package.json"))) {
	console.error(
		"\nThe controls submodule is empty. Run `git submodule update --init --recursive` first.\n"
	);
	process.exit(1);
}

if (!existsSync(join(controlsDir, "node_modules", ".bin", "wp-scripts"))) {
	console.log("Installing the controls dependencies...");

	try {
		// Same command as .github/workflows/deploy.yml.
		execSync("npm install --prefix controls --force", {
			cwd: root,
			stdio: "inherit",
		});
	} catch (error) {
		console.error("\n`npm install --prefix controls --force` failed.\n");
		process.exit(1);
	}
}

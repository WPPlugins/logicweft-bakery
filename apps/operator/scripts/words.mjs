// Writes src/Operator/Words.php from src/words.ts (`pnpm words`). Every placeholder needs a translators note in ABOUT.
import { readFileSync, writeFileSync } from 'node:fs';

const text = readFileSync('src/words.ts', 'utf8');
const body = text.slice(text.indexOf('= {') + 3, text.lastIndexOf('} as const'));
const entries = [];
for (const line of body.split('\n')) {
  const m = line.match(/^\s+([A-Za-z0-9]+): '((?:[^'\\]|\\.)*)',$/);
  if (m) entries.push([m[1], m[2].replace(/\\'/g, "'")]);
}
const ABOUT = {
  pendingSync: ['number of changes'], synced: ['number of changes'], syncDropped: ['number of changes'],
  printedAt: ['time'], sheetsToPrint: ['number of orders'], loadUnits: ['number of units'],
  loadOfLimit: ['units to make', "the bakery's daily limit"], orderCount: ['number of orders'],
  unitsOfLimit: ['units to make', 'daily limit'], valueUnits: ['option name', 'number of units'],
  withMessage: ['number of order lines'], alertDateConflict: ['number of orders'],
  alertOverLimit: ['number of limits'], nextStatus: ['status name'], stepBack: ['status name'],
  statusSaved: ['status name'], newOrders: ['number of orders'], orderTitle: ['order number'],
  quantity: ['quantity'], historyRow: ['previous status', 'new status'], dayUnits: ['number of units'],
  dayUnitsOfLimit: ['units booked', 'daily limit'], dayHeld: ['number of units'], dayOrders: ['number of orders'],
  dueOnCollection: ['order total with currency'], dueOnDelivery: ['order total with currency'],
  closedReason: ['reason'], closureRange: ['first day', 'last day'], signedInAs: ['user name and role'],
  signOutPending: ['number of changes'], version: ['version number'],
};
const lines = entries.map(([key, value]) => {
  const ph = [...value.matchAll(/%(?:(\d+)\$)?([sd])/g)];
  let note = null;
  if (ph.length > 0) {
    const about = ABOUT[key];
    if (!about) throw new Error(`No translators note for ${key}`);
    note = ph.length === 1 ? `/* translators: %${ph[0][2]}: ${about[0]}. */` : `/* translators: ${ph.map((p, i) => `${p[1] ?? i + 1}: ${about[i]}`).join(', ')}. */`;
  }
  const php = value.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  const row = `\t\t\t'${key}' => __( '${php}', 'logicweft-bakery' ),`;
  return note ? `\t\t\t${note}\n${row}` : row;
});
const width = Math.max(...entries.map(([key]) => key.length)) + 2;
const aligned = lines.map((line) => line.replace(/^(\t\t\t'[A-Za-z0-9]+')( => )/m, (_m, key, arrow) => key.padEnd(width + 3) + arrow));
writeFileSync('../../src/Operator/Words.php', `<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\\Bakery
 */

declare(strict_types=1);

namespace LogicWeft\\Bakery\\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by \`pnpm words\`; a Vitest test keeps them in
 * step). Built in the user's locale and sent in the config, so the app needs no JavaScript translation files.
 */
final class Words {

	/**
	 * Every word, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
${aligned.join('\n')}
		);
	}
}
`);

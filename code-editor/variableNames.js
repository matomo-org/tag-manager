/*!
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

// The server trims variable names in HTML, but replaces only the exact {{name}} in JavaScript
// function fields (WebContext). knownVariables is null until the variables are loaded.
export function isKnownVariableName(knownVariables, name, isExactMatch) {
  return !knownVariables || knownVariables.has(isExactMatch ? name : name.trim());
}

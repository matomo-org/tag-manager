/*!
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

import { parse, parseExpressionAt } from 'acorn';
import { IterMode } from '@lezer/common';
import { ensureSyntaxTree, syntaxTree } from '@codemirror/language';
import { isKnownVariableName } from './variableNames';

const PARSE_TIMEOUT_MS = 500;
const MAX_PROBLEMS = 100;
const TEMPLATE_VARIABLE_PATTERN = /\{\{([^{}\n]*)\}\}/g;
const ACORN_POSITION_SUFFIX = /\s*\(\d+:\d+\)$/;
const JSON_POSITION_PATTERN = /position (\d+)/;
const JSON_POSITION_SUFFIX = /\s*in JSON at position \d+.*$/;
const EXPRESSION_END_PATTERN = /^\s*;?\s*$/;
const JAVASCRIPT_TYPES = [
  '',
  'text/javascript',
  'application/javascript',
  'text/ecmascript',
  'application/ecmascript',
  'module',
];
const JSON_TYPES = ['application/json', 'application/ld+json'];
const ACORN_OPTIONS = { ecmaVersion: 'latest', allowHashBang: false };

// Returns the {{variable}} ranges that the server replaces. Unknown variables stay as text.
export function getTemplateVariableRanges(text, knownVariables = null, isExactMatch = false) {
  const ranges = [];
  let match = TEMPLATE_VARIABLE_PATTERN.exec(text);
  while (match) {
    if (isKnownVariableName(knownVariables, match[1], isExactMatch)) {
      ranges.push([match.index, match.index + match[0].length]);
    }
    match = TEMPLATE_VARIABLE_PATTERN.exec(text);
  }
  TEMPLATE_VARIABLE_PATTERN.lastIndex = 0;
  return ranges;
}

function isInRanges(position, ranges) {
  return ranges.some(([from, to]) => position >= from && position <= to);
}

function isInsideJsonString(text, position) {
  let isInString = false;
  for (let index = 0; index < position; index += 1) {
    if (isInString && text[index] === '\\') {
      index += 1;
    } else if (text[index] === '"') {
      isInString = !isInString;
    }
  }
  return isInString;
}

// Replaces each {{variable}} with a placeholder of the same length, so the parsers see valid
// code and the reported positions stay correct. In JSON a variable outside a string becomes a
// string, a variable inside a string becomes plain characters.
function maskTemplateVariables(text, offset, ranges, isJson) {
  let masked = text;
  ranges.forEach(([from, to]) => {
    const start = from - offset;
    const end = to - offset;
    if (start < 0 || end > text.length) {
      return;
    }
    const length = end - start;
    const placeholder = isJson && !isInsideJsonString(masked, start)
      ? `"${'_'.repeat(Math.max(0, length - 2))}"`
      : '_'.repeat(length);
    masked = masked.substring(0, start) + placeholder + masked.substring(end);
  });
  return masked;
}

function createProblem(from, to, message) {
  return { from, to: Math.max(from, to), message: message || null };
}

function cleanAcornMessage(message) {
  return message.replace(ACORN_POSITION_SUFFIX, '');
}

function checkJavaScriptProgram(code, offset, sourceType) {
  try {
    parse(code, { ...ACORN_OPTIONS, sourceType });
  } catch (error) {
    if (typeof error.pos === 'number') {
      return [createProblem(offset + error.pos, offset + error.pos, cleanAcornMessage(error.message))];
    }
    throw error;
  }
  return [];
}

function checkJavaScriptExpression(code) {
  let expression;
  try {
    expression = parseExpressionAt(code, 0, ACORN_OPTIONS);
  } catch (error) {
    if (typeof error.pos === 'number') {
      return [createProblem(error.pos, error.pos, cleanAcornMessage(error.message))];
    }
    throw error;
  }

  const rest = code.substring(expression.end);
  if (!EXPRESSION_END_PATTERN.test(rest)) {
    const position = expression.end + rest.search(/\S/);
    return [createProblem(position, position, 'Unexpected token')];
  }
  return [];
}

function checkJson(code, offset) {
  if (!code.trim()) {
    return [];
  }
  try {
    JSON.parse(code);
  } catch (error) {
    const match = JSON_POSITION_PATTERN.exec(error.message);
    const position = offset + (match ? Number(match[1]) : code.search(/\S/));
    return [createProblem(position, position, error.message.replace(JSON_POSITION_SUFFIX, ''))];
  }
  return [];
}

function readAttributeValue(state, attributeValue) {
  return state.sliceDoc(attributeValue.from, attributeValue.to).replace(/^["']|["']$/g, '');
}

function readScriptType(state, openTag) {
  let type = '';
  if (!openTag || openTag.name !== 'OpenTag') {
    return type;
  }
  openTag.getChildren('Attribute').forEach((attribute) => {
    const name = attribute.getChild('AttributeName');
    const value = attribute.getChild('AttributeValue');
    if (name && value && state.sliceDoc(name.from, name.to).toLowerCase() === 'type') {
      type = readAttributeValue(state, value).trim().toLowerCase();
    }
  });
  return type;
}

function findScriptBlocks(state, tree) {
  const blocks = [];
  tree.iterate({
    mode: IterMode.IgnoreMounts,
    enter(node) {
      if (node.name !== 'ScriptText') {
        return true;
      }
      blocks.push({
        from: node.from,
        to: node.to,
        type: readScriptType(state, node.node.prevSibling),
      });
      return false;
    },
  });
  return blocks;
}

function findHtmlParserErrors(tree, skipRanges) {
  const problems = [];
  tree.iterate({
    enter(node) {
      if (problems.length >= MAX_PROBLEMS) {
        return false;
      }
      const previous = problems[problems.length - 1];
      if (
        node.type.isError
        && !isInRanges(node.from, skipRanges)
        && !(previous && previous.from === node.from && previous.to === node.to)
      ) {
        problems.push(createProblem(node.from, node.to, null));
      }
      return true;
    },
  });
  return problems;
}

function checkHtml(state, variableRanges) {
  const tree = ensureSyntaxTree(state, state.doc.length, PARSE_TIMEOUT_MS) || syntaxTree(state);
  const scriptBlocks = findScriptBlocks(state, tree);
  const scriptRanges = scriptBlocks.map((block) => [block.from, block.to]);

  const problems = findHtmlParserErrors(tree, [...variableRanges, ...scriptRanges]);

  scriptBlocks.forEach((block) => {
    const isJson = JSON_TYPES.includes(block.type);
    if (!isJson && !JAVASCRIPT_TYPES.includes(block.type)) {
      return;
    }
    const code = maskTemplateVariables(
      state.sliceDoc(block.from, block.to),
      block.from,
      variableRanges,
      isJson,
    );
    problems.push(...(isJson
      ? checkJson(code, block.from)
      : checkJavaScriptProgram(code, block.from, block.type === 'module' ? 'module' : 'script')));
  });

  return problems.sort((a, b) => a.from - b.from).slice(0, MAX_PROBLEMS);
}

export function findSyntaxProblems(state, language, ignoreTemplateVariables, knownVariables = null) {
  const text = state.doc.toString();
  if (!text.trim()) {
    return [];
  }

  const variableRanges = ignoreTemplateVariables
    ? getTemplateVariableRanges(text, knownVariables, language !== 'html')
    : [];
  if (language === 'html') {
    return checkHtml(state, variableRanges);
  }
  return checkJavaScriptExpression(maskTemplateVariables(text, 0, variableRanges, false));
}

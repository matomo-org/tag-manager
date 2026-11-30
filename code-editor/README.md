# Code editor bundle

This folder holds the source of the code editor for the Custom HTML tag and the JavaScript
function variables. The editor uses CodeMirror 6 and acorn.

The build writes these files:

- `../vue/lib/code-editor/code-editor.min.js`: the editor bundle. It registers
  `window.TagManagerCodeEditor`.
- `../vue/lib/code-editor/code-editor.min.js.LICENSE.txt`: the versions and licences of the
  bundled packages.

`vue/src/CodeEditor/loadCodeEditor.ts` loads the bundle only on pages that show a code field.
For this reason, the bundle is not a part of the TagManager UMD, and `vue:build` does not
build it.

## When to rebuild

Rebuild the bundle after you change a file in this folder or a package version in
`package.json`. Commit the source change, `package-lock.json` and the two built files together.

## How to rebuild

1. Go to this folder.
2. Install the packages:

   ```bash
   npm ci
   ```

3. Build the bundle:

   ```bash
   npm run build
   ```

4. If the list of bundled packages changed, update the code editor entry in `../LEGALNOTICE`.

Node 24 is the recommended version. In ddev, run the commands with `ddev exec`, for example
`ddev exec "cd plugins/TagManager/code-editor && npm run build"`.

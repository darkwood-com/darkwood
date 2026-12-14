import { instantiate } from '@assemblyscript/loader';
import { existsSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import * as vscode from 'vscode';

export function activate(context: vscode.ExtensionContext) {
  context.subscriptions.push(vscode.commands.registerCommand('extension.reverseWord', async () => {
    const editor = vscode.window.activeTextEditor;
    if (!editor) return;

    const { document, selection } = editor;
    const { version } = document;
    let binary = resolve(__dirname, '../../uniflow-wasm-reverse-word/dist/optimized.wasm');
    if (!existsSync(binary)) {
      const files = await vscode.window.showOpenDialog({
        openLabel: 'Select trusted Reverse Word module',
        filters: { WebAssembly: ['wasm'] },
        canSelectMany: false,
      });
      if (!files?.length) return;
      binary = files[0].fsPath;
    }

    // WebAssembly imports are synchronous. Collect the suffix before entering WASM.
    const suffix = await vscode.window.showInputBox({ prompt: 'Suffix', value: 'toto' });
    if (suffix === undefined) return;
    const { exports: wasm } = await instantiate<{ reverseWord(word: number): number }>(
      await readFile(binary),
      { index: { prompt: (): number => wasm.__newString(suffix) } },
    );
    if (document.version !== version || editor !== vscode.window.activeTextEditor) return;
    const result = wasm.__getString(wasm.reverseWord(wasm.__newString(document.getText(selection))));
    await editor.edit(builder => builder.replace(selection, result));
  }));
}

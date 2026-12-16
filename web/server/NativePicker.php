<?php

declare(strict_types=1);

namespace KitUi;

require_once __DIR__.'/Guard.php';

/**
 * The Windows "Open" window for the Browse buttons (POST /api/pick, lead 2026-12-14): a browser's file dialog gives the
 * page no full path, so the kit's server, which runs on the same computer, shows the system dialog itself and returns
 * the path. Windows only: elsewhere the page keeps its own picker (POST /api/folders).
 *
 * It runs Windows PowerShell (STA) with an encoded command: the modern IFileOpenDialog through COM (files, or folders
 * with FOS_PICKFOLDERS), owned by an invisible top-most window so it opens in front of the browser. The kind and the
 * start folder go in environment variables, never in the command text. While the window is open this request waits
 * (php -S answers one request at a time), so the page shows that it waits.
 */
final class NativePicker
{
    public const KINDS = ['folder', 'doc'];

    private const SCRIPT = <<<'PS'
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Add-Type -AssemblyName System.Windows.Forms
Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;
public static class KitPick {
  [ComImport, Guid("DC1C5A9C-E88A-4dde-A5A1-60F82A20AEF7")] class FileOpenDialogRcw {}
  [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
  public struct Spec { [MarshalAs(UnmanagedType.LPWStr)] public string Name; [MarshalAs(UnmanagedType.LPWStr)] public string Pattern; }
  [ComImport, Guid("43826d1e-e718-42ee-bc55-a1e261c37bfe"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
  interface IShellItem {
    void BindToHandler(IntPtr pbc, ref Guid bhid, ref Guid riid, out IntPtr ppv);
    void GetParent(out IShellItem ppsi);
    void GetDisplayName(uint sigdn, [MarshalAs(UnmanagedType.LPWStr)] out string name);
    void GetAttributes(uint mask, out uint attribs);
    void Compare(IShellItem psi, uint hint, out int order);
  }
  [ComImport, Guid("42f85136-db7e-439c-85f1-e4075d135fc8"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
  interface IFileDialog {
    [PreserveSig] int Show(IntPtr parent);
    void SetFileTypes(uint count, [MarshalAs(UnmanagedType.LPArray)] Spec[] specs);
    void SetFileTypeIndex(uint index);
    void GetFileTypeIndex(out uint index);
    void Advise(IntPtr events, out uint cookie);
    void Unadvise(uint cookie);
    void SetOptions(uint fos);
    void GetOptions(out uint fos);
    void SetDefaultFolder(IShellItem psi);
    void SetFolder(IShellItem psi);
    void GetFolder(out IShellItem psi);
    void GetCurrentSelection(out IShellItem psi);
    void SetFileName([MarshalAs(UnmanagedType.LPWStr)] string name);
    void GetFileName([MarshalAs(UnmanagedType.LPWStr)] out string name);
    void SetTitle([MarshalAs(UnmanagedType.LPWStr)] string title);
    void SetOkButtonLabel([MarshalAs(UnmanagedType.LPWStr)] string text);
    void SetFileNameLabel([MarshalAs(UnmanagedType.LPWStr)] string label);
    void GetResult(out IShellItem psi);
  }
  [DllImport("shell32.dll", CharSet = CharSet.Unicode, PreserveSig = false)]
  static extern void SHCreateItemFromParsingName(string path, IntPtr pbc, ref Guid riid, out IShellItem item);
  public static string Pick(IntPtr owner, bool folder, string start) {
    var d = (IFileDialog)new FileOpenDialogRcw();
    uint fos; d.GetOptions(out fos);
    fos |= 0x40 | 0x800; // FOS_FORCEFILESYSTEM, FOS_PATHMUSTEXIST
    if (folder) { fos |= 0x20; d.SetTitle("Choose the folder to create the project in"); d.SetOkButtonLabel("Use this folder"); }
    else {
      fos |= 0x1000; // FOS_FILEMUSTEXIST
      d.SetTitle("Choose the client's document");
      d.SetFileTypes(2, new[] {
        new Spec { Name = "Client documents (Word, PDF, Markdown, text)", Pattern = "*.docx;*.pdf;*.md;*.markdown;*.txt" },
        new Spec { Name = "All files", Pattern = "*.*" } });
    }
    d.SetOptions(fos);
    if (!string.IsNullOrEmpty(start)) {
      try { Guid g = new Guid("43826d1e-e718-42ee-bc55-a1e261c37bfe"); IShellItem it; SHCreateItemFromParsingName(start, IntPtr.Zero, ref g, out it); d.SetFolder(it); } catch { }
    }
    int hr = d.Show(owner);
    if (hr == unchecked((int)0x800704C7)) return null; // cancelled
    if (hr != 0) return "!" + hr.ToString("X8");
    IShellItem res; d.GetResult(out res);
    string path; res.GetDisplayName(0x80058000, out path); // SIGDN_FILESYSPATH
    return path;
  }
}
'@
$form = New-Object System.Windows.Forms.Form
$form.TopMost = $true; $form.ShowInTaskbar = $false; $form.Opacity = 0
$form.StartPosition = 'CenterScreen'; $form.Size = New-Object System.Drawing.Size(1, 1)
$form.Show(); $form.Activate()
$path = [KitPick]::Pick($form.Handle, $env:KIT_PICK_KIND -eq 'folder', $env:KIT_PICK_START)
$form.Close()
if ($path -and $path.StartsWith('!')) { [Console]::Out.Write('FAIL:' + $path) } elseif ($path) { [Console]::Out.Write('PATH:' + $path) } else { [Console]::Out.Write('CANCEL') }
PS;

    public function __construct(private readonly string $os)
    {
    }

    public function available(): bool
    {
        return $this->os === 'windows' && $this->powershell() !== null;
    }

    /**
     * Shows the window and waits for it. @return ?string the chosen path, null when cancelled
     *
     * @throws UiError E_PICK when the window cannot be shown here (the page then uses its own picker)
     */
    public function pick(string $kind, string $start, string $tempRoot): ?string
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new UiError('E_PICK', 'Give "kind": folder or doc.');
        }
        $ps = $this->os === 'windows' ? $this->powershell() : null;
        if ($ps === null) {
            throw new UiError('E_PICK', 'The Windows Open window is not available on this computer.');
        }
        $out = rtrim($tempRoot, '\\/').DIRECTORY_SEPARATOR.'kit-ui-pick-'.bin2hex(random_bytes(6)).'.txt';
        $encoded = base64_encode((string) preg_replace('/(.)/s', "$1\0", self::SCRIPT)); // UTF-16LE: the script is ASCII
        $env = getenv();
        $env['KIT_PICK_KIND'] = $kind;
        $env['KIT_PICK_START'] = is_dir($start) ? $start : '';
        $spec = [0 => ['file', 'NUL', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $out.'.err', 'w']];
        $process = @proc_open([$ps, '-NoProfile', '-NonInteractive', '-STA', '-ExecutionPolicy', 'Bypass', '-EncodedCommand', $encoded], $spec, $pipes, null, $env, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            throw new UiError('E_PICK', 'Could not start Windows PowerShell for the Open window.');
        }
        proc_close($process);
        $text = (string) @file_get_contents($out);
        $err = trim((string) @file_get_contents($out.'.err'));
        @unlink($out);
        @unlink($out.'.err');
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (str_starts_with($text, 'PATH:')) {
            return trim(substr($text, 5), "\r\n");
        }
        if (str_starts_with($text, 'CANCEL')) {
            return null;
        }

        throw new UiError('E_PICK', 'The Windows Open window could not be shown'.($text.$err !== '' ? ' ('.substr(trim($text.' '.$err), 0, 300).')' : '').'.');
    }

    private function powershell(): ?string
    {
        $root = getenv('SystemRoot') ?: 'C:\\Windows';
        $exe = $root.'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';

        return is_file($exe) ? $exe : null;
    }
}

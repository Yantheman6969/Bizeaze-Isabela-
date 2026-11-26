param(
    [string]$Source = (Join-Path $PSScriptRoot "..\docs\PROJECT_DOCUMENTATION_CHAPTERS_1_TO_5.md"),
    [string]$Destination = (Join-Path $PSScriptRoot "..\docs\BIZEASE_PROJECT_DOCUMENTATION_CHAPTERS_1_TO_5.docx")
)

$ErrorActionPreference = "Stop"
Add-Type -AssemblyName System.Web

function Encode([string]$Value) {
    return [System.Web.HttpUtility]::HtmlEncode($Value)
}

function Inline([string]$Value) {
    $safe = Encode $Value
    $safe = [regex]::Replace($safe, '\*\*(.+?)\*\*', '<strong>$1</strong>')
    $safe = [regex]::Replace($safe, '`(.+?)`', '<code>$1</code>')
    $safe = [regex]::Replace($safe, '\[([^\]]+)\]\(([^\)]+)\)', '<a href="$2">$1</a>')
    return $safe
}

$lines = Get-Content -LiteralPath $Source
$html = [System.Text.StringBuilder]::new()
[void]$html.AppendLine(@'
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
@page { size: A4; margin: 1in; }
body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; line-height: 1.35; color: #202020; }
h1 { font-size: 18pt; color: #243b53; page-break-before: always; margin-top: 28pt; }
h1:first-of-type { page-break-before: auto; }
h2 { font-size: 14pt; color: #334e68; margin-top: 20pt; }
h3 { font-size: 12pt; color: #486581; margin-top: 14pt; }
p { margin: 0 0 8pt 0; }
table { width: 100%; border-collapse: collapse; margin: 10pt 0; font-size: 9.5pt; }
th { background: #d9e8f5; font-weight: bold; }
th, td { border: 1px solid #8aa4b8; padding: 5pt; vertical-align: top; text-align: left; }
pre { white-space: pre-wrap; font-family: Consolas, monospace; font-size: 8.5pt; background: #f3f6f8; border: 1px solid #cbd5dd; padding: 8pt; }
code { font-family: Consolas, monospace; font-size: 9pt; }
blockquote { border-left: 3px solid #5b8db8; margin: 10pt 0; padding-left: 10pt; color: #3e566b; }
li { margin-bottom: 4pt; }
a { color: #1c5d99; }
</style></head><body>
'@)

$inCode = $false
$inList = $false
$inTable = $false

function Close-Blocks {
    if ($script:inList) { [void]$script:html.AppendLine("</ul>"); $script:inList = $false }
    if ($script:inTable) { [void]$script:html.AppendLine("</tbody></table>"); $script:inTable = $false }
}

for ($index = 0; $index -lt $lines.Count; $index++) {
    $line = [string]$lines[$index]
    $next = if ($index + 1 -lt $lines.Count) { [string]$lines[$index + 1] } else { "" }

    if ($line -match '^```') {
        Close-Blocks
        if ($inCode) { [void]$html.AppendLine("</pre>") } else { [void]$html.AppendLine("<pre>") }
        $inCode = -not $inCode
        continue
    }
    if ($inCode) { [void]$html.AppendLine((Encode $line)); continue }
    if ($line -match '^\|.*\|\s*$') {
        $cells = @($line.Trim('|').Split('|') | ForEach-Object { $_.Trim() })
        if ($next -match '^\|[\s\-:|]+\|\s*$') {
            Close-Blocks
            [void]$html.AppendLine("<table><thead><tr>")
            foreach ($cell in $cells) { [void]$html.AppendLine("<th>$(Inline $cell)</th>") }
            [void]$html.AppendLine("</tr></thead><tbody>")
            $inTable = $true
            $index++
        } else {
            if (-not $inTable) { [void]$html.AppendLine("<table><tbody>"); $inTable = $true }
            [void]$html.AppendLine("<tr>")
            foreach ($cell in $cells) { [void]$html.AppendLine("<td>$(Inline $cell)</td>") }
            [void]$html.AppendLine("</tr>")
        }
        continue
    }
    if ($line -match '^\s*$') { Close-Blocks; continue }
    if ($line -match '^---\s*$') { Close-Blocks; [void]$html.AppendLine("<hr>"); continue }
    if ($line -match '^(#{1,3})\s+(.+)$') {
        Close-Blocks
        $level = $Matches[1].Length
        [void]$html.AppendLine("<h$level>$(Inline $Matches[2])</h$level>")
        continue
    }
    if ($line -match '^>\s?(.*)$') { Close-Blocks; [void]$html.AppendLine("<blockquote>$(Inline $Matches[1])</blockquote>"); continue }
    if ($line -match '^[-*]\s+(.+)$') {
        if (-not $inList) { Close-Blocks; [void]$html.AppendLine("<ul>"); $inList = $true }
        [void]$html.AppendLine("<li>$(Inline $Matches[1])</li>")
        continue
    }
    if ($line -match '^\d+\.\s+(.+)$') {
        if (-not $inList) { Close-Blocks; [void]$html.AppendLine("<ul>"); $inList = $true }
        [void]$html.AppendLine("<li>$(Inline $Matches[1])</li>")
        continue
    }
    Close-Blocks
    [void]$html.AppendLine("<p>$(Inline $line)</p>")
}
Close-Blocks
[void]$html.AppendLine("</body></html>")

$htmlPath = [System.IO.Path]::ChangeExtension($Destination, ".html")
[System.IO.File]::WriteAllText($htmlPath, $html.ToString(), [System.Text.UTF8Encoding]::new($false))

$word = $null
$document = $null
try {
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $document = $word.Documents.Open($htmlPath)
    $document.SaveAs([ref]$Destination, [ref]16)
} finally {
    if ($document) { $document.Close() }
    if ($word) { $word.Quit() }
    if (Test-Path -LiteralPath $htmlPath) { Remove-Item -LiteralPath $htmlPath -Force }
}

Write-Output "Created $Destination"

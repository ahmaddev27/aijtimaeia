<#
Recalculate a workbook in Microsoft Excel, report formulas that evaluate to errors, and save it so the file
carries computed values (openpyxl writes formulas without them). Optionally prints the displayed text of one
range, to check computed values by eye.

Usage: powershell -NoProfile -File excel_recalc.ps1 -Path <workbook.xlsx> [-Sheet <name> -Range <A1:K12>]
Exit code 1 when any formula evaluates to an error.
#>
param(
    [Parameter(Mandatory)][string]$Path,
    [string]$Sheet,
    [string]$Range
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$XL_FORMULAS = -4123
$XL_ERRORS = 16

function Get-SpecialCells($range, $type, $value) {
    # SpecialCells throws when nothing matches, which here simply means "none".
    try { if ($null -eq $value) { $range.SpecialCells($type) } else { $range.SpecialCells($type, $value) } } catch { $null }
}

$fullPath = (Resolve-Path $Path).Path
$excel = New-Object -ComObject Excel.Application
$excel.Visible = $false
$excel.DisplayAlerts = $false
$errorCount = 0
try {
    $workbook = $excel.Workbooks.Open($fullPath)
    $excel.CalculateFull()
    $formulaCount = 0
    foreach ($worksheet in $workbook.Worksheets) {
        $formulas = Get-SpecialCells $worksheet.UsedRange $XL_FORMULAS $null
        if ($formulas) { $formulaCount += $formulas.Count }
        $errors = Get-SpecialCells $worksheet.UsedRange $XL_FORMULAS $XL_ERRORS
        if (-not $errors) { continue }
        foreach ($cell in $errors.Cells) {
            $errorCount++
            "error: $($worksheet.Name)!$($cell.Address($false, $false)) = $($cell.Text)   formula: $($cell.Formula)"
        }
    }
    "formulas: $formulaCount, errors: $errorCount"

    if ($Sheet -and $Range) {
        foreach ($row in $workbook.Worksheets.Item($Sheet).Range($Range).Rows) {
            ($row.Cells | ForEach-Object { $_.Text }) -join ' | '
        }
    }
    $workbook.Save()
    $workbook.Close($false)
}
finally {
    $excel.Quit()
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($excel)
}
if ($errorCount -gt 0) { exit 1 }

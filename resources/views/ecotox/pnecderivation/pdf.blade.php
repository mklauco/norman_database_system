<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>NORMAN PNEC {{ $derivation->der_id }}</title>
  <style>
    @page { margin: 40px 40px 50px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #000; }
    h2 { font-size: 15pt; margin: 0 0 8px 0; }
    h3 { font-size: 12pt; margin: 6px 0; }
    p { margin: 4px 0; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #000; padding: 3px; vertical-align: top; }
    th { background: #000; color: #fff; text-align: center; }
    td.group { background: #15803d; color: #fff; font-weight: bold; }
    tr.alt td { background: #f0f0f0; }
    .center { text-align: center; }
    .title { text-align: center; }
    .title h2 { font-size: 18pt; }
    .page-break { page-break-before: always; }
    dt { font-weight: bold; }
    dd { margin: 0 0 8px 0; }
  </style>
</head>
<body>
  

  <div class="title">
    @if ($logo)
      <img src="{{ $logo }}" style="height: 90px;" alt="NORMAN">
    @endif
    <h2>NORMAN Association</h2>
    <p>&nbsp;</p>
    <h2>Derivation of a PNEC<sub>{{ $subscript }}</sub> ({{ $derivation->pnec_type }})</h2>
    <p>for</p>
    <h2>{{ $substance?->name ?? $derivation->substance_name }}</h2>
    <p>&nbsp;</p>
    @if ($author)
      <h3><span style="font-weight: normal;">by</span> {{ $author['name'] }}<br>{{ $author['organisation'] }}</h3>
    @endif
    <p>&nbsp;</p>
    <p>{{ $derivation->date }}</p>
  </div>

  <div class="page-break"></div>
  <h2>1 CHEMICAL IDENTITY</h2>
  <table>
    @php
      $identity = [
        'Norman SusDat ID' => $substance?->prefixed_code,
        'Common name' => $substance?->name,
        'Chemical name (IUPAC)' => $substance?->name_iupac,
        'Smiles' => $substance?->smiles,
        'StdInChIKey' => $substance?->stdinchikey,
        'CAS number' => $substance?->cas_number,
        'Molecular formula' => $substance?->molecular_formula,
        'Monoisotopic mass (g/mol)' => $substance?->mass_iso,
      ];
    @endphp
    @foreach ($identity as $label => $value)
      <tr class="{{ $loop->odd ? 'alt' : '' }}"><td style="width: 30%;">{{ $label }}</td><td>{{ $value }}</td></tr>
    @endforeach
    <tr>
      <td>Molecular structure</td>
      <td>
        @if ($structureImage)
          <img src="{{ $structureImage }}" style="height: 150px;" alt="{{ $substance?->name }}">
        @else
          Not available
        @endif
      </td>
    </tr>
    <tr class="alt"><td>DTXSID - DashBoard ID</td><td>{{ $substance?->dtxid }}</td></tr>
  </table>

  <div class="page-break"></div>
  <h2>2 Predicted No Effect Concentration (PNEC)</h2>
  <table style="width: auto;">
    <tr>
      <th style="background: #fff; border: none;"></th>
      <th>Value</th>
      <th>Remarks</th>
    </tr>
    <tr>
      <td>{{ $derivation->pnec_type }} [µg/L]</td>
      <td class="center">{{ $round($derivation->value) }}</td>
      <td class="center">{{ $derivation->remarks }}</td>
    </tr>
  </table>

  @foreach ([['3.1 Acute', $acute], ['3.2 Chronic', $chronic]] as [$heading, $records])
    <div class="page-break"></div>
    <h2>{{ $heading }} Aquatic Ecotoxicity used for risk assessment</h2>
    @if ($records !== [])
      <table>
        <thead>
          <tr>
            <th>Taxonomic group</th><th>Compartment</th><th style="width: 18%;">Test endpoint</th><th style="width: 18%;">Exposure</th>
            <th style="width: 3%;">Op.</th><th style="width: 9%;">Effect value [µg/L]</th><th style="width: 9%;">Measured/nominal</th>
            <th style="width: 10%;">Reliability</th><th>Reference</th><th style="width: 4%;">Vote</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($records as $record)
            <tr>
              <td>{{ $record['taxonomic_group'] }}</td>
              <td>{{ $record['matrix_habitat'] }}</td>
              <td><i>{{ $record['scientific_name'] }}</i><br>{{ $record['endpoint'] }} | {{ $record['duration'] }}</td>
              <td>{{ $record['exposure_regime'] }} | pH {{ $record['ph'] }}<br>{{ $record['test_item'] }} | {{ $record['purity'] }}</td>
              <td class="center">{{ $record['concentration_qualifier'] }}</td>
              <td>{{ $round($record['concentration_value']) }}</td>
              <td>{{ $record['measured_or_nominal'] }}</td>
              <td class="center">{{ $record['reliability_study'] }}</td>
              <td>{{ $record['reference_id'] }}</td>
              <td class="center">{{ $record['vote'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  @endforeach

  @if ($hasKeyStudy)
    <div class="page-break"></div>
    <h2>4 PNEC derivation</h2>
    <table>
      <tr>
        <th style="width: 10%;">PNEC type</th><th style="width: 20%;">Test endpoint</th><th style="width: 10%;">Effect value<br>[µg/L]</th>
        <th style="width: 12%;">PNEC derivation<br>Method</th><th style="width: 5%;">AF</th><th style="width: 35%;">Justification</th><th style="width: 8%;">PNEC value<br>[µg/L]</th>
      </tr>
      <tr>
        <td>{{ $derivation->pnec_type }}</td>
        <td><i>{{ $derivation->scientific_name }}</i><br>{{ $derivation->endpoint }} | {{ $derivation->duration }} | {{ $derivation->effect_measurement }}</td>
        <td>{{ $round($derivation->der_concentration) }}</td>
        <td>{{ $derivation->derivation_method }}</td>
        <td>{{ $derivation->AF }}</td>
        <td>{{ $derivation->justification }}</td>
        <td>{{ $round($derivation->value) }}</td>
      </tr>
    </table>
  @endif

  @if ($references !== [])
    <div class="page-break"></div>
    <h2>5 References</h2>
    <dl>
      @foreach ($references as $reference)
        <dt>{{ $reference->reference_id }}</dt>
        <dd>{{ $reference->authors }} ({{ $reference->year_publication }})<br>{{ $reference->study_title }}<br>{{ $reference->bibliographic_source }}</dd>
      @endforeach
    </dl>
  @endif

  <div class="page-break"></div>
  <h2>Annex 1: Acute and Chronic Aquatic Ecotoxicity not used for risk assessment</h2>
  @if ($annex1 !== [])
    <table>
      <thead>
        <tr>
          <th>Taxonomic group</th><th>Compartment</th><th style="width: 18%;">Test endpoint</th><th>Test type</th>
          <th style="width: 18%;">Exposure</th><th style="width: 10%;">Reliability</th><th>Reference</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($annex1 as $record)
          <tr>
            <td>{{ $record['taxonomic_group'] }}</td>
            <td>{{ $record['matrix_habitat'] }}</td>
            <td><i>{{ $record['scientific_name'] }}</i><br>{{ $record['endpoint'] }} | {{ $record['duration'] }}</td>
            <td>{{ $record['test_type'] }}</td>
            <td>{{ $record['exposure_regime'] }} | pH {{ $record['ph'] }}<br>{{ $record['test_item'] }} | {{ $record['purity'] }}</td>
            <td class="center">{{ $record['reliability_study'] }}</td>
            <td>{{ $record['reference_id'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <div class="page-break"></div>
  <h2>Annex 2: Metadata PNEC entry</h2>
  <table>
    <thead><tr><th>Parameter</th><th>Database entry</th></tr></thead>
    <tbody>
      @foreach ($annex2 as $group)
        <tr><td colspan="2" class="group">{{ $group['group'] }}</td></tr>
        @foreach ($group['rows'] as $row)
          <tr class="{{ $loop->odd ? '' : 'alt' }}"><td style="width: 35%;">{{ $row['label'] }}</td><td>{{ $row['value'] }}</td></tr>
        @endforeach
      @endforeach
    </tbody>
  </table>

  @if ($hasKeyStudy)
    <div class="page-break"></div>
    <h2>Annex 3: Metadata key study</h2>
    <table>
      <thead><tr><th>Parameter</th><th>Original database entry</th><th>Final database entry</th></tr></thead>
      <tbody>
        @foreach ($annex3 as $group)
          <tr><td colspan="3" class="group">{{ $group['group'] }}</td></tr>
          @foreach ($group['rows'] as $row)
            <tr class="{{ $loop->odd ? '' : 'alt' }}"><td style="width: 25%;">{{ $row['label'] }}</td><td>{{ $row['original'] }}</td><td>{{ $row['final'] }}</td></tr>
          @endforeach
        @endforeach
      </tbody>
    </table>
  @endif
</body>
</html>

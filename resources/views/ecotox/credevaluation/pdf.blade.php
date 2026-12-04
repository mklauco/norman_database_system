<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>CRED {{ $recordId }}</title>
  <style>
    @page { margin: 20px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5pt; color: #000; }
    h1 { font-size: 9pt; margin: 0 0 4px 0; }
    p { margin: 2px 0; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #555; padding: 2px 3px; vertical-align: top; }
    th { background: #ddd; text-align: left; }
    .main td { background: #000; color: #fff; font-weight: bold; }
    .num { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; background: #eee; }
  </style>
</head>
<body>
  @php
    $fmt = fn (float $n): string => $service->format($n);
    $pdfTotal = array_sum(array_column($built['mains'], 'pdfScore'));
    $evaluation = $final !== null ? ($service::EVALUATIONS[(int) $final->cred_final_evaluation] ?? '') : '';
  @endphp

  <h1>CRED evaluation: {{ $expert->full_name }}</h1>
  <p><strong>Biotest ID: {{ $recordId }}</strong></p>
  @if ($final !== null)
    <p>Summary evaluation: {{ $evaluation }}</p>
    <p>Summary final comment: {{ $final->cred_final_comment }}</p>
  @endif

  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Question</th>
        <th>Parameter</th>
        <th>Value</th>
        <th>Edit</th>
        <th>Screening score</th>
        <th>Max score</th>
        <th>Comment</th>
        <th>Evaluation</th>
        <th>Score</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($built['mains'] as $main)
        <tr class="main">
          <td>{{ $main['number'] }}</td>
          <td colspan="4">{{ $main['text'] }}</td>
          <td class="num">{{ $fmt($main['screening']) }}</td>
          <td class="num">{{ $fmt($main['effectiveMax']) }}</td>
          <td>{{ $main['comment'] }}</td>
          <td>{{ $service->scoreName($main['saved']) }}</td>
          <td class="num">{{ $fmt($main['pdfScore']) }}</td>
        </tr>
        @foreach ($main['subs'] as $sub)
          @php $rows = max(count($sub['params']), 1); @endphp
          @for ($i = 0; $i < $rows; $i++)
            @php $p = $sub['params'][$i] ?? null; @endphp
            <tr>
              @if ($i === 0)
                <td rowspan="{{ $rows }}">{{ $sub['letter'] }}</td>
                <td rowspan="{{ $rows }}">{{ $sub['text'] }}</td>
              @endif
              <td>{{ $p['label'] ?? '' }}</td>
              <td>{{ $p['value'] ?? '' }}</td>
              <td>{{ $p['lastEditor'] ?? '' }}</td>
              <td class="num">{{ $p ? $fmt($p['screening']) : '' }}</td>
              @if ($i === 0)
                <td rowspan="{{ $rows }}" class="num">{{ $fmt($sub['max']) }}</td>
                <td rowspan="{{ $rows }}">{{ $sub['comment'] }}</td>
                <td rowspan="{{ $rows }}">{{ $service->scoreName($sub['shown']) }}</td>
                <td rowspan="{{ $rows }}" class="num">{{ $fmt($sub['savedScore']) }}</td>
              @endif
            </tr>
          @endfor
        @endforeach
      @endforeach
      <tr class="total">
        <td colspan="5">Total score:</td>
        <td class="num">{{ $fmt($built['totalScreening']) }}</td>
        <td class="num">{{ $fmt($max) }}</td>
        <td colspan="2"></td>
        <td class="num">{{ $fmt($pdfTotal) }}</td>
      </tr>
      <tr class="total">
        <td colspan="5">Total score [%]:</td>
        <td class="num">{{ $fmt($screeningPercent) }}</td>
        <td></td>
        <td colspan="2"></td>
        <td class="num">{{ $fmt($scorePercent) }}</td>
      </tr>
    </tbody>
  </table>
</body>
</html>

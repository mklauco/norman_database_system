<x-app-layout>
  <x-slot name="header">
    @include('ecotox.header')
  </x-slot>
  
  
  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900" x-data="{ expertsOnly: false }" x-on:keydown.escape.window="expertsOnly = false">
          @php($isCredExpert = auth()->check() && auth()->user()->hasAnyRole(['super_admin', 'admin', 'ecotox']))

          <div x-cloak x-show="expertsOnly" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" x-on:click.self="expertsOnly = false">
            <div class="max-w-lg rounded-lg bg-white p-6 shadow-xl" role="dialog" aria-modal="true">
              <p class="text-gray-700">This module is for ecotox experts only. If you wish to contribute as an ecotox expert in NORMAN, please contact us via <a href="mailto:norman@ei.sk" class="link-lime-text">norman@ei.sk</a>.</p>
              <div class="mt-4 text-right">
                <button type="button" class="btn-clear" x-on:click="expertsOnly = false">Close</button>
              </div>
            </div>
          </div>
          
          <!-- Title -->
          <h1 class="text-2xl font-bold text-gray-800 mb-4">
            NORMAN Ecotoxicology Database
          </h1>
          
          <!-- Description -->
          <p class="text-gray-700 leading-relaxed mb-4">
            The Ecotoxicology Database contains – for substances listed in the <a href="{{ route('substances.search.filter') }}" class="link-lime-text">NORMAN Substance Database</a> – <a href="{{ route('ecotox.data.search.filter') }}" class="link-lime-text">experimental endpoints</a> from ecotox tests as well as quality targets from different regulatory contexts.
          </p>
          
          <!-- Subheading -->
          <h2 class="text-lg font-bold text-gray-800 mb-2">The Ecotoxicology Database</h2>
          
          <p class="text-gray-700 leading-relaxed mb-4">
            The term <a href="{{ route('ecotox.lowestpnec.index') }}" class="link-lime-text">Lowest PNECs</a> refers to quality targets which are suggested by experts for prioritisation purposes. They are obtained experimentally or predicted by QSAR models. The Ecotoxicology Database provides a transparent tool to help experts in:
          </p>
          
          <!-- Bulleted List -->
          <ul class="list-disc list-inside text-gray-700 mb-4">
            <li>the identification of the reliable ecotoxicity studies, based on the @if ($isCredExpert)<a href="{{ route('ecotox.credevaluation.search.filter') }}" class="link-lime-text">CRED</a>@else<a href="#" class="link-lime-text" x-on:click.prevent="expertsOnly = true">CRED</a>@endif (Criteria for Reporting and Evaluating ecotoxicity Data) classification system;</li>              
            <li>the online @if ($isCredExpert)<a href="{{ route('ecotox.pnecderivation.index') }}" class="link-lime-text">derivation of Quality Targets</a>@else<a href="#" class="link-lime-text" x-on:click.prevent="expertsOnly = true">derivation of Quality Targets</a>@endif for each matrix and regulatory framework based on selected 'reliable' ecotoxicity studies, using a built-in software tool implementing the requirements of the EC guidelines;</li>
            <li>the compilation of all existing <a href="{{ route('ecotox.quality.search.filter') }}" class="link-lime-text">Quality Targets</a> from different regulatory frameworks;</li>
            <li>the final selection of the Lowest PNEC value for substance prioritisation purposes, agreed upon as a result of Europe-wide expert consultations. </li>
          </ul>
          
          <!-- Additional Information -->
          <p class="text-gray-700 leading-relaxed mb-4">
            No. of substances in the database:
          </p>
          <ul class="list-disc list-inside text-gray-700 mb-4">
            <li>No. of substances with Lowest PNEC: <strong>{{ isset($totals['substances_with_lowest_pnec']) ? number_format((int) $totals['substances_with_lowest_pnec'], 0, '.', ' ') : 'n/a' }}</strong></li>
            <li>No. of substances with verified(*) Lowest PNEC: <strong>{{ isset($totals['substances_with_verified_lowest_pnec']) ? number_format((int) $totals['substances_with_verified_lowest_pnec'], 0, '.', ' ') : 'n/a' }}</strong></li>
            <li>No. of experimental endpoint values: <strong>{{ isset($totals['experimental_endpoint_values']) ? number_format((int) $totals['experimental_endpoint_values'], 0, '.', ' ') : 'n/a' }}</strong></li> 
            <li>No. of substances with experimental data: <strong>{{ isset($totals['substances_with_experimental_data']) ? number_format((int) $totals['substances_with_experimental_data'], 0, '.', ' ') : 'n/a' }}</strong></li>
          </ul>
          <p class="text-gray-700 leading-relaxed mb-4">
            (*) Experimental and predicted Lowest PNECs, which were voted by NORMAN ecotoxicology experts are addressed as 'verified'.
          </p>
          
        </div>
        
        
      </div>
    </div>
  </div>
  
</x-app-layout>
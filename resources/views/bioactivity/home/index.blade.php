<x-app-layout>
  <x-slot name="header">
    @include('bioactivity.header')
  </x-slot>

  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          <h1 class="text-2xl font-bold text-gray-800 mb-4">
            NORMAN Bioactivity Database
          </h1>

          <p class="text-gray-700 leading-relaxed mb-4">
            The NORMAN Bioactivity Database provides experimental data on the biological activity and toxicity of individual chemicals relevant to water quality, supporting mixture modelling, the selection of appropriate bioassays, chemical risk assessment, and the prioritisation of substances for environmental monitoring and suspects for confirmation.

          </p>

          <h2 class="text-lg font-bold text-gray-800 mb-2">
            How to submit data
          </h2>
          <hr class="border-t-2 border-lime-500 mb-4">
          <p class="text-gray-700 leading-relaxed mb-4">
            Data Collection Templates (DCT) for this module are being prepared. Once released, they will be available on the <a href="{{ route('templates.specific.index', ['code' => 'bioactivity']) }}" class="link-lime-text">DCT Download</a> page.
          </p>
        </div>
      </div>
    </div>
  </div>
</x-app-layout>

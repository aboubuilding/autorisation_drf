@extends('documents._page')

@section('services')
    <strong>CABINET<br>SECRÉTARIAT GÉNÉRAL</strong><br>Direction des Ressources Forestières
@endsection

@section('corps')
    @foreach ($b['vus'] as $vu)<p>{{ $vu }}</p>@endforeach
    <p><strong><u>Article 1<sup>er</sup></u> :</strong> {{ $b['article_1'] }}</p>
    @yield('articles')
@endsection

@extends('layouts.admin')

@section('title', 'مسار مرجعي — حصتك')
@section('page_title', 'مسار معطّل')

@section('content')
@php
    abort(404, 'مسار مرجعي مُعطّل — استخدم لوحة طلبات التوظيف.');
@endphp
@endsection
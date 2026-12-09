@php
    // Hidden breadcrumb (a custom page with its breadcrumb switched off): when the page's own
    // content has an H1, the hidden title is not a heading, so that H1 stays the only one.
    $crumb_hidden = in_array(optional(request()->route())->getName(), ['homepage', 'frontend.dynamic.page'])
        && empty($page_post->breadcrumb_status);
    $crumb_tag = $crumb_hidden && empty($page_post->page_builder_status)
        && stripos((string) ($page_post->content ?? ''), '<h1') !== false ? 'p' : 'h1';
@endphp
<section class="breadcrumb-area breadcrumb-bg navbar-variant-{{get_static_option('navbar_variant')}}"
    {!! render_background_image_markup_by_attachment_id(get_static_option('site_breadcrumb_bg')) !!}
>
    <div class="container

         @if($crumb_hidden)
             d-none
        @endif

    ">
        <div class="row">
            <div class="col-lg-12">
                <div class="breadcrumb-inner">
                    @if(request()->query('author')!='')
                        <{{ $crumb_tag }} class="page-title">{{request()->query('author')}}</{{ $crumb_tag }}>
                        <ul class="page-list">
                            <li><a href="{{url('/')}}">{{__('Home')}}</a></li>
                            <li><a href="{{url('/blog')}}">@yield('page-title')</a></li>
                            <li>    Author:  {{request()->query('author')}}</li>
                        </ul>
                      
                    @else   
                        <{{ $crumb_tag }} class="page-title">@yield('page-title')</{{ $crumb_tag }}>
                        <ul class="page-list">
                            <li><a href="{{url('/')}}">{{__('Home')}}</a></li>
                            @php
                            $pages_list = ['list','author','blog','work','service','product','career_with_us','events','knowledgebase','donation','appointment','courses'];
                            @endphp
                          
                            @foreach($pages_list as $page)
                              
                                @if(
    request()->is(get_static_option($page.'_page_slug')) ||
    request()->is(get_static_option($page.'_page_slug').'/*')
)

                                <li><a href="{{url('/').'/'.get_static_option($page.'_page_slug')}}">{{get_static_option($page.'_page_' . $user_select_lang_slug . '_name')}}</a></li>
                                @endif
                            @endforeach
                            <li>@yield('page-title')</li>
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

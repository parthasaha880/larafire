{{--
    Universal layout entry. Resolves to:
      - firewall::layouts.foundation  (Foundation <x-module-layout>)
      - configured host view          (any Blade that @yields content)
      - firewall::layouts.standalone  (self-contained Larafire shell)

    Override with FIREWALL_UI_LAYOUT=auto|standalone|foundation|{view.name}
--}}
@include(app(\Larafire\Support\UiLayout::class)->bodyView())

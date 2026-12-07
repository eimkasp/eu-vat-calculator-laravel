import SwiftUI
import UIKit

@main
struct EUVATInfoApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var appDelegate

    @State private var store = RatesStore()
    @State private var router = AppRouter()
    @State private var favourites = FavouritesStore()
    @State private var calculator = CalculatorModel()
    @State private var validator = ValidatorModel()
    @State private var comparison = ComparisonModel()
    @State private var toasts = ToastCenter()

    @Environment(\.scenePhase) private var scenePhase

    init() {
        // Every text field gets the system's own clear button while it is being edited.
        UITextField.appearance().clearButtonMode = .whileEditing
    }

    var body: some Scene {
        WindowGroup {
            RootView()
                .environment(store)
                .environment(router)
                .environment(favourites)
                .environment(calculator)
                .environment(validator)
                .environment(comparison)
                .environment(toasts)
                .environment(\.locale, AppLocale.current)
                .tint(Palette.action)
                .task(id: scenePhase) {
                    if scenePhase == .active {
                        await store.refreshIfStale()
                    }
                }
        }
    }
}

/// The tabs in the order they appear. The app opens on the calculator: most people come for a total.
/// The comparison is a view of the rates, so it opens inside the Countries tab rather than as a tab of its own.
enum AppTab: Hashable {
    case calculator, rates, validator, history
}

/// The screens the Countries tab can push: a country, or the comparison.
enum RatesRoute: Hashable {
    case country(String)
    case compare
}

/// Which tab is showing and what each stack has open. Country screens are identified by ISO code,
/// so they survive a refresh of the data.
@MainActor
@Observable
final class AppRouter {
    var tab: AppTab = .calculator
    var ratesPath: [RatesRoute] = []
    var historyPath: [String] = []

    /// Shows the comparison in the Countries tab, on top of whatever the tab has open there.
    func openComparison() {
        if tab == .rates {
            if ratesPath.last != .compare {
                ratesPath.append(.compare)
            }
        } else {
            ratesPath = [.compare]
            tab = .rates
        }
    }
}

struct RootView: View {
    @Environment(AppRouter.self) private var router

    private let quickActions = QuickActionCenter.shared

    var body: some View {
        @Bindable var router = router

        TabView(selection: $router.tab) {
            CalculatorView()
                .tabItem { Label(L10n.bottomNavCalculator, systemImage: "plus.forwardslash.minus") }
                .tag(AppTab.calculator)

            RatesView()
                .tabItem { Label(L10n.countries, systemImage: "globe.europe.africa") }
                .tag(AppTab.rates)

            ValidatorView()
                .tabItem { Label(L10n.bottomNavValidator, systemImage: "checkmark.seal") }
                .tag(AppTab.validator)

            HistoryView()
                .tabItem { Label(L10n.bottomNavHistory, systemImage: "clock.arrow.circlepath") }
                .tag(AppTab.history)
        }
        .toasts()
        .task {
            quickActions.register()
            openRequestedTab()
        }
        .onChange(of: quickActions.requested) { openRequestedTab() }
    }

    /// Opens the tool a Home Screen shortcut asked for.
    private func openRequestedTab() {
        guard let destination = quickActions.requested else { return }

        switch destination {
        case .rates: router.tab = .rates
        case .validator: router.tab = .validator
        case .compare: router.openComparison()
        }

        quickActions.requested = nil
    }
}

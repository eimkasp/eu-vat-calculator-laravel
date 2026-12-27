import SwiftUI
import UIKit

/// The shortcuts under the app's icon on the Home Screen: straight to a tool.
@MainActor
@Observable
final class QuickActionCenter {
    static let shared = QuickActionCenter()

    /// Where a shortcut can lead.
    enum Destination: Hashable {
        case rates, validator, compare
    }

    /// The place a shortcut asked for, until the interface has opened it.
    var requested: Destination?

    private static let tabs: [(type: String, destination: Destination, icon: String)] = [
        ("rates", .rates, "globe.europe.africa"),
        ("validator", .validator, "checkmark.seal"),
        ("compare", .compare, "rectangle.split.2x1"),
    ]

    /// Lists the shortcuts in the interface language. iOS keeps them until they are set again.
    func register() {
        UIApplication.shared.shortcutItems = Self.tabs.map { entry in
            UIApplicationShortcutItem(
                type: entry.type,
                localizedTitle: Self.title(entry.destination),
                localizedSubtitle: nil,
                icon: UIApplicationShortcutIcon(systemImageName: entry.icon)
            )
        }
    }

    @discardableResult
    func handle(_ item: UIApplicationShortcutItem) -> Bool {
        guard let entry = Self.tabs.first(where: { $0.type == item.type }) else { return false }

        requested = entry.destination

        return true
    }

    private static func title(_ destination: Destination) -> String {
        switch destination {
        case .rates: L10n.countryPageVatRates
        case .validator: L10n.viesPageNavTitle
        case .compare: L10n.navCompare
        }
    }
}

/// Gives the scene a delegate, which is where iOS hands over a Home Screen shortcut.
final class AppDelegate: NSObject, UIApplicationDelegate {
    func application(
        _ application: UIApplication,
        configurationForConnecting connectingSceneSession: UISceneSession,
        options: UIScene.ConnectionOptions
    ) -> UISceneConfiguration {
        let configuration = UISceneConfiguration(name: nil, sessionRole: connectingSceneSession.role)
        configuration.delegateClass = SceneDelegate.self

        return configuration
    }
}

final class SceneDelegate: NSObject, UIWindowSceneDelegate {
    /// The app was closed when the shortcut was chosen.
    func scene(_ scene: UIScene, willConnectTo session: UISceneSession, options connectionOptions: UIScene.ConnectionOptions) {
        if let item = connectionOptions.shortcutItem {
            QuickActionCenter.shared.handle(item)
        }
    }

    /// The app was in the background when the shortcut was chosen.
    func windowScene(_ windowScene: UIWindowScene, performActionFor shortcutItem: UIApplicationShortcutItem) async -> Bool {
        QuickActionCenter.shared.handle(shortcutItem)
    }
}

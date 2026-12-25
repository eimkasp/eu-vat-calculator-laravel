import XCTest

/// The typical use of the app at a pace a person can follow, for the screen recording App Review asks for.
/// It runs only when `scripts/review-recording.sh` asks for it, which records the iPhone's screen meanwhile:
/// the regular test runs skip it.
@MainActor
final class ReviewWalkthrough: XCTestCase {
    private var app: XCUIApplication!

    override func setUp() async throws {
        try XCTSkipUnless(ProcessInfo.processInfo.environment["REVIEW_WALKTHROUGH"] == "1", "Runs for the review recording only.")

        continueAfterFailure = true
        app = XCUIApplication()
        app.launchArguments += ["-AppleLanguages", "(en)", "-AppleLocale", "en_IE"]
        app.launchArguments += ["-calculator.country", "IE", "-compare.countries", "(IE, DE)"]
    }

    func testTypicalUse() {
        // Launch from the Home Screen: the app opens on the calculator.
        XCUIDevice.shared.press(.home)
        pause(2)
        app.launch()
        XCTAssertTrue(app.navigationBars["VAT calculator"].waitForExistence(timeout: 15))
        pause(3)

        // Add VAT to an amount, then try the reduced rate and taking VAT out.
        let amount = app.textFields["Amount (excl. VAT)"]
        XCTAssertTrue(amount.waitForExistence(timeout: 5))
        amount.tap()
        pause(1)
        amount.typeText("250")
        pause(2.5)
        tapIfPresent(app.buttons["dismissKeyboard"])
        pause(2)
        tapIfPresent(app.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", "Reduced (")).firstMatch)
        pause(2.5)
        tapIfPresent(app.buttons["Remove VAT"])
        pause(3)
        tapIfPresent(app.buttons["Add VAT"])
        pause(1.5)

        // Every country's rate, then one country in full.
        tab("Countries")
        pause(2.5)
        tapIfPresent(app.buttons["Reduced rate"].firstMatch)
        pause(2.5)
        tapIfPresent(app.buttons["Standard rate"].firstMatch)
        pause(1.5)
        let france = app.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", "France")).firstMatch
        if !france.isHittable { app.swipeUp() }
        tapIfPresent(france)
        pause(3)
        app.swipeUp()
        pause(2.5)
        app.swipeUp()
        pause(2.5)
        app.swipeDown()
        app.swipeDown()
        pause(1)
        app.navigationBars.buttons.element(boundBy: 0).tap()
        pause(1.5)

        // Check a VAT number in VIES.
        tab("Validator")
        pause(2)
        tapIfPresent(app.buttons["Try LT100019070512"])
        pause(2)
        tapIfPresent(app.buttons["Validate"])
        let answer = app.descendants(matching: .any).matching(NSPredicate(
            format: "label CONTAINS %@ OR label CONTAINS %@ OR label CONTAINS %@",
            "Valid VAT number", "Not a valid VAT number", "temporarily unavailable"
        )).firstMatch
        _ = answer.waitForExistence(timeout: 20)
        pause(4)

        // Two countries side by side, then a third: the comparison opens from the Countries tab.
        tab("Countries")
        pause(1)
        tapIfPresent(app.navigationBars.buttons["Compare countries"])
        pause(3)
        let choose = app.buttons["Choose a country"]
        if choose.waitForExistence(timeout: 3) {
            choose.tap()
            pause(1.5)
            let field = app.searchFields.firstMatch
            if field.waitForExistence(timeout: 3) {
                field.tap()
                field.typeText("Italy")
                pause(1.5)
                tapIfPresent(app.buttons.matching(NSPredicate(format: "label BEGINSWITH %@", "Italy")).firstMatch)
            }
        }
        pause(3)
        app.swipeUp()
        pause(2)

        // The history of rate changes, filtered to increases.
        tab("History")
        pause(3)
        tapIfPresent(app.buttons["Increases"])
        pause(3)
        app.swipeUp()
        pause(2)

        // Back where the app started.
        tab("Calculator")
        pause(3)
    }

    private func tab(_ name: String) {
        let button = app.tabBars.buttons[name].exists ? app.tabBars.buttons[name] : app.buttons[name].firstMatch
        XCTAssertTrue(button.waitForExistence(timeout: 10))
        button.tap()
    }

    private func tapIfPresent(_ element: XCUIElement) {
        if element.waitForExistence(timeout: 5), element.isHittable {
            element.tap()
        }
    }

    /// Lets the viewer read the screen before the next step.
    private func pause(_ seconds: TimeInterval) {
        Thread.sleep(forTimeInterval: seconds)
    }
}

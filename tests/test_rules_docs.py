import sys
import tempfile
import unittest
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules_local

ORDER = """<?php
namespace App\\Order\\Domain;

use Vendor\\Base\\Aggregate;

final class Order extends Model implements
    Priced,
    Named
{
    use Stamps;

    public const string ZONE = 'x';
    private int $total = 0;

    public function __construct(private readonly ?string $channelId, public private(set) int|float $fee)
    {
        array_map(static function () use ($channelId) {}, []);
    }

    private function place(): void
    {
        switch ($this->total) {
            case Unknown:
                break;
        }
    }
}
"""

SOURCES = {
    "src/Order/Domain/Order.php": ORDER,
    "src/Order/Domain/Model.php": "<?php\nabstract class Model extends Root {\n    public function id() {}\n}\n",
    "src/Order/Domain/Root.php": "<?php\nclass Root {\n    protected function root() {}\n}\n",
    "src/Order/Domain/Priced.php": "<?php\ninterface Priced {\n    public function price();\n}\n",
    "src/Order/Domain/Named.php": "<?php\ninterface Named {\n    const NAME = 1;\n}\n",
    "src/Order/Domain/Stamps.php": "<?php\ntrait Stamps {\n    public function stamp() {}\n}\n",
    "src/Order/Domain/Status.php": "<?php\nenum Status: string {\n    case Open = 'open';\n}\n",
    "src/Order/Domain/OrderDesk.php": "<?php\nfinal class OrderDesk {\n    public function grant() {}\n}\n",
    "src/Stock/Domain/Desk.php": "<?php\nfinal class Desk {\n    public function grant() {}\n}\n",
    "src/Stock/Domain/Release.php": "<?php\nfinal class Release {\n    public function ship() {}\n}\n",
    "src/Design/Domain/Release.php": "<?php\nfinal class Release {\n    public function draw() {}\n}\n",
    "src/Order/Infrastructure/Repository.php": "<?php\nuse Vendor\\Base\\Aggregate;\nfinal class Repository extends Aggregate {\n    public function mine() {}\n}\n",
    "src/Shared/Domain/DomainException.php": "<?php\nclass DomainException extends \\DomainException {}\n",
    "src/Order/Domain/InvalidOrder.php": "<?php\nuse App\\Shared\\Domain\\DomainException;\nclass InvalidOrder extends DomainException {}\n",
    "tests/Support/ActsAsUser.php": "<?php\ntrait ActsAsUser {\n    public function actingAs() {}\n}\n",
    "tests/Unit/OrderTest.php": "<?php\nfinal class OrderTest extends TestCase {}\n",
    "fixtures/Story/SeasonStory.php": "<?php\nfinal class SeasonStory {\n    public function build() {}\n}\n",
    "e2e/soak/worker.spec.js": "",
    "assets/vue/money.test.ts": "",
    "assets/node_modules/lib/vendor.spec.js": "",
}


class DocsReferencesRuleTest(unittest.TestCase):
    def found(self, page, path="docs/business/orders.md"):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            sources = dict(SOURCES)
            if page is not None:
                sources[path] = page
            for name, content in sources.items():
                (root / name).parent.mkdir(parents=True, exist_ok=True)
                (root / name).write_text(content, encoding="utf-8")
            files = [(name, text) for name, text in SOURCES.items() if name.startswith(("src/", "tests/"))]
            return list(rules_local.rule_docs_references(str(root), files, {}))

    def test_a_missing_member_gives_page_line_and_every_class_of_src_that_has_it(self):
        self.assertEqual(
            [("docs/a/b/c.md", 2, "`Order::grant`: Order has no such member: grant is declared by Desk, OrderDesk")],
            self.found("# Title\n| `Order::grant()` |\n", "docs/a/b/c.md"),
        )

    def test_every_wrong_reference_is_reported(self):
        page = "`Order::gone()` `Order::$gone` `Status::GONE`\n`SeasonStory::gone` `Release::gone` `ActsAsUser::gone`"
        self.assertEqual([1, 1, 1, 2, 2, 2], [line for _, line, _ in self.found(page)])

    def test_members_of_the_class_and_of_its_ancestors_are_found(self):
        self.assertEqual([], self.found(
            "`Order::place()` `Order::ZONE` `Order::$total` `Order::$channelId` `Order::$fee` `Order::class`\n"
            "`Order::id` `Order::root` `Order::price` `Order::NAME` `Order::stamp`\n"
            "`Status::Open` `Status::cases` `Status::from` `Status::tryFrom` `ActsAsUser::actingAs` `SeasonStory::build`"
        ))

    def test_classes_and_inherited_members_that_are_not_ours_are_left_alone(self):
        self.assertEqual([], self.found(
            "`ManagerRegistry::resetManager` `Class::method` `X::class` `file::function` `LockMode::` `Repository::find` `InvalidOrder::getMessage`"
        ))

    def test_one_of_the_classes_sharing_a_short_name_is_enough(self):
        self.assertEqual([], self.found("`Release::ship` `Release::draw`"))

    def test_existing_tests_and_specs_are_found(self):
        self.assertEqual([], self.found(
            "`OrderTest` `OrderTest.php` `tests/Unit/OrderTest.php` `e2e/soak/worker.spec.js` `worker.spec.js`\n"
            "`*.test.ts` `money.test.ts` `tests/…/*Test.php`, then OrderTest."
        ))

    def test_missing_tests_and_specs_are_reported(self):
        for written in (
            "GoneTest", "GoneTest.php", "gone.spec.js", "gone.test.ts", "vendor.spec.js", "*.dom.test.js",
            "tests/Functional/OrderTest.php", "e2e/worker.spec.js", "tests/Unit/*GatewayContractTest.php",
        ):
            with self.subTest(written):
                self.assertEqual([("docs/business/orders.md", 1, "`%s`: no such test file" % written)], self.found("`%s`" % written))

    def test_nothing_to_read_reports_nothing(self):
        self.assertEqual([], self.found(None))
        self.assertEqual([], self.found("no reference here"))

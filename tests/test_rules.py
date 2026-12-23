import json
import os
import subprocess
import sys
import tempfile
import unittest
from unittest import mock
from pathlib import Path


sys.path.insert(0, str(Path(__file__).parents[1] / "bin"))
import rules
import rules_local


class StaticLintRulesTest(unittest.TestCase):
    def fixture_tree(self):
        return tempfile.TemporaryDirectory()

    def write(self, root, path, content):
        target = root / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(content, encoding="utf-8")

    def test_translation_namespace_keys_must_match(self):
        with self.fixture_tree() as directory:
            root = Path(directory)
            self.write(root, "assets/vue/i18n/en/orders.json", '{"list": {"title": "Orders"}}')
            self.write(root, "assets/vue/i18n/fr/orders.json", '{"list": {"title": "Commandes", "empty": "Aucune"}}')

            problems = list(rules.rule_translations(root))

        self.assertTrue(any("missing in fr" not in why and "missing in en" in why for _, _, why in problems))

    def test_native_specialized_controls_are_rejected(self):
        problems = list(rules.rule_native_controls(
            "assets/vue/components/orders/OrderForm.vue",
            '<input type="date" />\n<select v-model="status" />',
            {},
        ))

        self.assertEqual(2, len(problems))

    def test_inline_phpstan_suppression_is_rejected(self):
        problems = list(rules.rule_phpstan_suppression(
            "src/Order/Domain/Order.php",
            '<?php\n// @phpstan-ignore-next-line\n$result = unknown();\n',
            {},
        ))

        self.assertEqual(1, len(problems))

    def test_json_decode_is_rejected_outside_infrastructure(self):
        problems = list(rules.rule_json_decode(
            "src/Order/Application/PlaceOrder/PlaceOrderHandler.php",
            "<?php\n$payload = json_decode($body, true);\n",
            {},
        ))

        self.assertEqual(1, len(problems))

    def test_file_responsibility_limits_are_ratchets(self):
        with self.fixture_tree() as directory:
            root = Path(directory)
            self.write(root, "src/Order/Domain/Order.php", "\n" * 863)

            problems = list(rules.rule_file_limits(root, {"fileLimits": {
                "src/Order/Domain/Order.php": 862,
            }}))

        self.assertEqual(1, len(problems))

    def build_problems(self, edits, untracked=None):
        with self.fixture_tree() as directory:
            root = Path(directory)
            git = lambda *args: subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=root, check=True, capture_output=True)
            git("init", "-q", "-b", "main")
            for path in ("Makefile", "common.mk", "bin/rules.py", "src/a.php"):
                self.write(root, path, "a")
            git("add", "-A")
            git("commit", "-qm", "base")
            git("checkout", "-qb", "feature")
            for path, content in edits.items():
                self.write(root, path, content)
            git("commit", "-qam", "change")
            for path, content in (untracked or {}).items():
                self.write(root, path, content)
            with mock.patch.dict(os.environ, {"RULES_BASE": "main"}):
                return [path for path, _, _ in rules.rule_build(root)]

    def test_build_files_change_in_a_pull_request_of_their_own(self):
        self.assertEqual(["Makefile"], self.build_problems({"Makefile": "b", "src/a.php": "b"}))
        self.assertEqual(["common.mk"], self.build_problems({"common.mk": "b", "src/a.php": "b"}))
        self.assertEqual(["Makefile"], self.build_problems({"Makefile": "b"}, untracked={"src/new.php": "b"}))
        self.assertEqual([], self.build_problems({"Makefile": "b", "common.mk": "b", "bin/rules.py": "b"}))
        self.assertEqual([], self.build_problems({"src/a.php": "b"}))


class LocalRulesTest(unittest.TestCase):
    def scan(self, rule, path, text):
        return list(rules_local.PER_FILE[rule](path, text, {}))

    def test_a_mutation_awaited_before_its_success_toast_is_rejected(self):
        self.assertEqual(1, len(self.scan("silent-mutation", "assets/vue/pages/ProductsPage.vue", "    await archive(product.id);\n\n    toast.success(t('x'));\n")))
        self.assertEqual([], self.scan("silent-mutation", "assets/vue/pages/ProductsPage.vue", "    if (await toast.attempt(() => archive(id), t('x'))) await load();\n"))
        self.assertEqual([], self.scan("silent-mutation", "assets/vue/pages/ProductsPage.vue", "    await load();\n    form.value = null;\n    toast.success(t('x'));\n"))

    def test_a_page_shows_its_success_toast_through_use_mutation(self):
        self.assertEqual(1, len(self.scan("toast-outside-mutation", "assets/vue/pages/ProductsPage.vue", "    toast.success(t('x'));\n")))
        self.assertEqual([], self.scan("toast-outside-mutation", "assets/vue/pages/ProductsPage.vue", "    const archive = useMutation(archiveProduct, t('x'));\n"))
        self.assertEqual([], self.scan("toast-outside-mutation", "assets/vue/composables/useMutation.ts", "    if (message) toast.success(message);\n"))
        self.assertEqual([], self.scan("toast-outside-mutation", "assets/vue/composables/useSaved.ts", "        toast.success(message);\n"))
        self.assertEqual([], self.scan("toast-outside-mutation", "assets/vue/pages/ProductsPage.vue", "    await done(t('x'));\n"))
        self.assertEqual([], self.scan("toast-outside-mutation", "assets/vue/pages/ProductsPage.vue", "    await run(() => archive(id), t('x'));\n"))

    def test_a_page_shows_no_success_message_through_toast_attempt(self):
        path = "assets/vue/pages/ProductsPage.vue"
        self.assertEqual(1, len(self.scan("toast-outside-mutation", path, "    await toast.attempt(() => archive(id), t('x'));\n")))
        self.assertEqual(1, len(self.scan("toast-outside-mutation", path, "    await toast.attempt(action, successMessage);\n")))
        self.assertEqual([], self.scan("toast-outside-mutation", path, "    await toast.attempt(() => archive(id, force));\n"))
        self.assertEqual([], self.scan("toast-outside-mutation", path, "    await toast.attempt(() => (on ? check(order.id) : uncheck(order.id)));\n"))

    def test_a_page_awaiting_two_writes_in_a_row_is_rejected(self):
        path = "assets/vue/pages/SupplierOrdersPage.vue"
        two = "    const order = await create(payload);\n\n    await orderRestock(id, order.id);\n"
        self.assertEqual(1, len(self.scan("sequential-writes", path, two)))
        self.assertEqual([], self.scan("sequential-writes", path, "    await create(payload);\n    await load();\n"))
        self.assertEqual([], self.scan("sequential-writes", path, "    await create(payload);\n}\n\nasync function other() {\n    await load();\n    await orderRestock(id);\n"))
        self.assertEqual([], self.scan("sequential-writes", "assets/vue/composables/usePlanning.js", two))

    def test_a_page_header_holds_one_primary_and_no_icon_only_button(self):
        path = "assets/vue/pages/EventDetailPage.vue"

        def header(body):
            return "<template>\n    <AppLayout :title=\"t('x')\">\n        <template #actions>\n%s        </template>\n    </AppLayout>\n</template>\n" % body

        two = "            <BaseButton>A</BaseButton>\n            <BaseButton variant=\"primary\">B</BaseButton>\n"
        self.assertEqual(1, len(self.scan("page-header", path, header(two))))
        confirm = "            <BaseButton>A</BaseButton>\n            <ConfirmButton\n                variant=\"primary\"\n                label=\"B\"\n            />\n"
        self.assertEqual(1, len(self.scan("page-header", path, header(confirm))))
        one = "            <BaseButton variant=\"secondary\">A</BaseButton>\n            <ConfirmButton label=\"D\" />\n            <BaseButton @click=\"go\">B</BaseButton>\n"
        self.assertEqual([], self.scan("page-header", path, header(one)))
        self.assertEqual(1, len(self.scan("page-header", path, header("            <IconButton :icon=\"X\" label=\"x\" />\n"))))
        self.assertEqual(1, len(self.scan("page-header", path, header("            <ConfirmButton :icon=\"Trash2\" label=\"x\" />\n"))))
        inner = "<template>\n    <AppLayout title=\"x\">\n        <BaseCard>\n            <template #actions>\n                <BaseButton>A</BaseButton><BaseButton>B</BaseButton>\n            </template>\n        </BaseCard>\n    </AppLayout>\n</template>\n"
        self.assertEqual([], self.scan("page-header", path, inner))
        self.assertEqual([], self.scan("page-header", "assets/vue/components/x/Y.vue", header(two)))

    def test_minus_one_sent_for_a_missing_value_is_rejected(self):
        self.assertEqual(1, len(self.scan("sentinel", "assets/vue/components/products/ProductForm.vue", "price: form.price ?? -1,\n")))
        self.assertEqual([], self.scan("sentinel", "assets/vue/components/products/ProductForm.vue", "price: form.price ?? -10,\n"))

    def test_connectors_never_repeat_the_remote_message(self):
        line = "throw new ServiceUnreachable('SumUp', $exception->getMessage());\n"
        self.assertEqual(1, len(self.scan("remote-message", "src/Integration/Infrastructure/Connector/SumUp/SumUpApiGateway.php", line)))
        self.assertEqual([], self.scan("remote-message", "src/Identity/Infrastructure/Security/Accounts/AccountsAuthenticator.php", line))

    def test_the_domain_does_not_read_the_clock(self):
        self.assertEqual(2, len(self.scan("domain-clock", "src/Product/Domain/Product.php", "$a = new \\DateTimeImmutable();\n$b = new DateTimeImmutable('now');\n")))
        self.assertEqual([], self.scan("domain-clock", "src/Product/Domain/Product.php", "$a = new \\DateTimeImmutable($at);\n"))
        self.assertEqual([], self.scan("domain-clock", "src/Order/Application/PlaceOrder/PlaceOrderHandler.php", "$a = new \\DateTimeImmutable();\n"))

    def test_json_is_decoded_in_infrastructure_or_presentation_only(self):
        line = "$data = json_decode($body, true);\n"
        self.assertEqual(1, len(self.scan("json-decode", "src/Order/Application/PlaceOrder/PlaceOrderHandler.php", line)))
        self.assertEqual([], self.scan("json-decode", "src/Integration/Infrastructure/Connector/Etsy/EtsyApiGateway.php", line))
        self.assertEqual([], self.scan("json-decode", "src/Shared/Presentation/Api/ProblemResponse.php", line))

    def test_every_source_file_sits_in_a_context_layer(self):
        self.assertEqual([], self.scan("layout", "src/Kernel.php", "<?php\n"))
        self.assertEqual([], self.scan("layout", "src/Order/Domain/Order.php", "<?php\n"))
        self.assertEqual(1, len(self.scan("layout", "src/Order/Order.php", "<?php\n")))
        self.assertEqual(1, len(self.scan("layout", "src/Domain/Order/Order.php", "<?php\n")))
        self.assertEqual(1, len(self.scan("layout", "src/Shop/Domain/Order.php", "<?php\n")))

    def test_only_handlers_save(self):
        line = "        $this->transaction->saveChanges();\n"
        self.assertEqual(1, len(self.scan("save-outside-handler", "src/Integration/Application/ServiceCredentials.php", line)))
        self.assertEqual([], self.scan("save-outside-handler", "src/Order/Application/PlaceOrder/PlaceOrderHandler.php", line))

    def test_a_route_that_skips_the_request_transaction_must_be_listed(self):
        text = "<?php\n#[OwnTransaction('remote calls')]\nfinal class ImportController {}\n"
        self.assertEqual(1, len(self.scan("own-transaction", "src/Integration/Presentation/Api/ImportController.php", text)))
        self.assertEqual([], self.scan("own-transaction", "src/Integration/Presentation/Api/ImportController.php", "<?php\nfinal class ImportController {}\n"))
        self.assertEqual([], self.scan("own-transaction", "tests/Support/EndToEnd/RollbackController.php", text))
        listed = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))["allow"]["own-transaction"]
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) for path in listed))

    def test_a_listed_route_must_still_carry_the_attribute(self):
        path = "src/Integration/Presentation/Api/ImportController.php"
        config = {"allow": {"own-transaction": [path]}}
        carrying = "<?php\n#[OwnTransaction('remote calls')]\nfinal class ImportController {}\n"
        self.assertEqual(1, len(self.repo("own-transaction-listed", [(path, "<?php\nfinal class ImportController {}\n")], config)))
        self.assertEqual(1, len(self.repo("own-transaction-listed", [], config)))
        self.assertEqual([], self.repo("own-transaction-listed", [(path, carrying)], config))

    def restricted_in_repo(self, path, text):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        return self.repo("restricted", [(path, text)], config)

    def test_an_inventory_is_compared_with_a_creation_marker_never_a_row_id(self):
        path = "src/Stock/Application/WithdrawalCancellation.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "        if (!$stock->countedAfter($line->id())) {\n")))
        self.assertEqual(1, len(self.restricted_in_repo("src/Stock/Domain/StockLots.php", "            if (!$counted($lot->id())) {\n")))
        self.assertEqual([], self.restricted_in_repo(path, "        if (!$stock->countedAfter($line->takenWith())) {\n"))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Domain/StockLots.php", "            if (!$counted($lot->receivedWith())) {\n"))
        keeper = "src/Stock/Application/SaleStock.php"
        self.assertEqual(1, len(self.restricted_in_repo(keeper, "            $this->cancellation->cancel($stock, $order->eventId(), $line->id(), $line->quantity());\n")))
        self.assertEqual([], self.restricted_in_repo(keeper, "            $this->cancellation->cancel($stock, $order->eventId(), $line->takenWith(), $line->quantity());\n"))
        self.assertEqual(1, len(self.restricted_in_repo(path, "                if ($line->isFor($key) && $line->id()->compare($check->id()) > 0) {\n")))
        self.assertEqual([], self.restricted_in_repo(path, "                if ($line->isFor($key) && $line->takenWith()->compare($check->id()) > 0) {\n"))

    def test_a_form_never_opens_in_a_side_drawer(self):
        path = "assets/vue/pages/OrdersPage.vue"
        self.assertEqual(1, len(self.restricted_in_repo(path, '<BaseModal v-model:open="formOpen" :title="t(\'x\')" variant="drawer">\n')))
        self.assertEqual([], self.restricted_in_repo(path, '<BaseModal v-model:open="formOpen" :title="t(\'x\')" variant="large">\n'))

    def test_a_lot_copy_built_with_new_self_keeps_the_marker_of_its_original(self):
        path = "src/Stock/Domain/StockLot.php"
        lost = "    public function copyFor(StockItem $item): self\n    {\n        $copy = new self($item, $this->quantity);\n\n        return $copy;\n    }\n"
        kept = "    public function copyFor(StockItem $item): self\n    {\n        $copy = new self($item, $this->quantity);\n        $copy->receivedWith = $this->receivedWith;\n\n        return $copy;\n    }\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, lost)))
        self.assertEqual([], self.restricted_in_repo(path, kept))
        self.assertEqual([], self.restricted_in_repo(path, "    public function received(StockItem $item): self\n    {\n        return new self($item, 1);\n    }\n"))

    def test_a_copy_with_a_fresh_id_keeps_the_marker_of_its_original(self):
        path = "src/Order/Domain/OrderLine.php"
        lost = "    public function copyInto(Order $order): self\n    {\n        $copy = clone $this;\n        $copy->id = new Ulid();\n        return $copy;\n    }\n"
        kept = "    public function copyInto(Order $order): self\n    {\n        $copy = clone $this;\n        $copy->id = new Ulid();\n        $copy->takings = $this->takings;\n        return $copy;\n    }\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, lost)))
        self.assertEqual([], self.restricted_in_repo(path, kept))
        self.assertEqual([], self.restricted_in_repo("src/Purchasing/Domain/SupplierOrderLine.php", lost))

    def test_a_get_route_writes_nothing(self):
        path = "src/Order/Presentation/Api/ShowOrderController.php"
        route = "#[Route('/api/orders/{id}', methods: ['GET'])]\n"
        owning = "<?php\n%s#[OwnTransaction('remote calls')]\nfinal class ShowOrderController {}\n" % route
        committing = "<?php\n%sfinal class ShowOrderController {\n    public function __invoke() { $this->transaction->saveChanges(); }\n}\n" % route
        reading = "<?php\n%sfinal class ShowOrderController {\n    public function __invoke() { return $this->orders->find(); }\n}\n" % route
        posting = "<?php\n#[Route('/api/orders', methods: ['POST'])]\n#[OwnTransaction('remote calls')]\nfinal class PlaceOrderController {}\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, owning)))
        self.assertEqual(1, len(self.restricted_in_repo(path, committing)))
        self.assertEqual([], self.restricted_in_repo(path, reading))
        self.assertEqual([], self.restricted_in_repo("src/Order/Presentation/Api/PlaceOrderController.php", posting))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Presentation/Web/ServiceCallbackController.php", owning))

    def test_a_get_route_does_not_use_a_handler_that_writes(self):
        controller = "src/Order/Presentation/Api/ShowOrderController.php"
        handler = "src/Order/Application/ShowOrder/ShowOrderHandler.php"
        route = "<?php\nuse App\\Order\\Application\\ShowOrder\\ShowOrderHandler;\n#[Route('/api/orders/{id}', methods: ['%s'])]\nfinal class ShowOrderController {}\n"
        writing = "<?php\nfinal class ShowOrderHandler {\n    public function __invoke() { $this->transaction->saveChanges(); }\n}\n"
        applying = "<?php\nfinal class ShowOrderHandler {\n    public function __invoke() { $this->atomically->apply(fn () => 1); }\n}\n"
        reading = "<?php\nfinal class ShowOrderHandler {\n    public function __invoke() { return $this->orders->find(); }\n}\n"
        self.assertEqual(1, len(self.repo("get-handler-writes", [(controller, route % "GET"), (handler, writing)], {})))
        self.assertEqual(1, len(self.repo("get-handler-writes", [(controller, route % "GET"), (handler, applying)], {})))
        self.assertEqual([], self.repo("get-handler-writes", [(controller, route % "GET"), (handler, reading)], {}))
        self.assertEqual([], self.repo("get-handler-writes", [(controller, route % "POST"), (handler, writing)], {}))
        self.assertEqual([], self.repo("get-handler-writes", [(controller, route % "GET"), (handler, writing)], {"getHandlersThatWrite": {handler: "by protocol"}}))
        self.assertEqual(1, len(self.repo("get-handler-writes", [], {"getHandlersThatWrite": {handler: "by protocol"}})))

    def test_a_decimal_amount_is_not_turned_into_cents_with_a_float(self):
        path = "src/Integration/Infrastructure/Connector/SumUp/SumUpPayloadMapper.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "        return (int) round((float) $euros * 100);\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "        return (int) round($this->adjustment * 100);\n")))
        self.assertEqual([], self.restricted_in_repo(path, "        return Money::fromDecimal($euros)->amount();\n"))
        self.assertEqual([], self.restricted_in_repo(path, "        return round($average * self::POPULAR_PERCENT / 100, 1);\n"))
        self.assertEqual([], self.restricted_in_repo("tests/Unit/Shared/Domain/MoneyTest.php", "        $x = round($y * 100);\n"))

    def test_a_required_field_of_a_connector_payload_has_no_default(self):
        mapper = "src/Integration/Infrastructure/Connector/Fnac/FnacPayloadMapper.php"
        for line in (
            "        $code = Json::string($transaction['transaction_code'] ?? '');\n",
            "        $paid = Json::number($transaction['amount'] ?? 0);\n",
            "        $at = Json::string($receipt['create_timestamp'] ?? '0');\n",
            "        $placed = new \\DateTimeImmutable(Json::string($transaction['timestamp']));\n",
        ):
            self.assertEqual(1, len(self.restricted_in_repo(mapper, line)), line)
        self.assertEqual([], self.restricted_in_repo(mapper, "        $code = Required::string('Fnac', $transaction, 'transaction_code');\n"))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Infrastructure/Connector/Etsy/EtsyConnector.php", "        $id = Json::string($receipt['receipt_id'] ?? '');\n"))
        sumup = "src/Integration/Infrastructure/Connector/SumUp/SumUpPayloadMapper.php"
        self.assertEqual(1, len(self.restricted_in_repo(sumup, "        $code = Json::string($transaction['transaction_code'] ?? '');\n")))
        self.assertEqual([], self.restricted_in_repo(sumup, "        $tip = Json::number($transaction['tip_amount'] ?? 0);\n"))
        website = "src/Integration/Infrastructure/Connector/Website/WebsitePayloadMapper.php"
        for line in (
            "        $id = trim(Json::string($order['id'] ?? ''));\n",
            "        $goods = self::whole($order['goods'] ?? null, 0);\n",
            "        $price = self::whole($line['unitPrice'] ?? null, 0);\n",
            "        $placedAt = self::instant($order['placedAt'] ?? null);\n",
        ):
            self.assertEqual(1, len(self.restricted_in_repo(website, line)), line)
        self.assertEqual([], self.restricted_in_repo(website, "        $id = RequiredField::string('Website', $order, 'id');\n"))
        self.assertEqual([], self.restricted_in_repo(website, "        $reference = trim(Json::string($order['reference'] ?? ''));\n"))

    def test_every_ordering_ends_with_the_id_of_its_rows(self):
        repository = "src/Design/Infrastructure/Persistence/Doctrine/DoctrineDesignRepository.php"
        self.assertEqual(1, len(self.restricted_in_repo("src/Event/Domain/Event.php", "    #[ORM\\OrderBy(['createdAt' => 'ASC'])]\n")))
        self.assertEqual([], self.restricted_in_repo("src/Event/Domain/Event.php", "    #[ORM\\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Domain/Order.php", "    #[ORM\\OrderBy(['id' => 'ASC'])]\n"))
        self.assertEqual(1, len(self.restricted_in_repo(repository, "            ->orderBy('d.createdAt', 'DESC');\n")))
        self.assertEqual(1, len(self.restricted_in_repo(repository, "            ->orderBy('r.name', 'ASC')\n            ->addOrderBy('p.name', 'ASC')\n            ->getQuery();\n")))
        self.assertEqual([], self.restricted_in_repo(repository, "            ->orderBy('d.createdAt', 'DESC')\n            ->addOrderBy('d.id', 'ASC');\n"))
        self.assertEqual([], self.restricted_in_repo(repository, "        return $q->orderBy('r.leadDays', 'DESC')->addOrderBy('r.id')->getQuery()->getResult();\n"))
        self.assertEqual([], self.restricted_in_repo(repository, "        return $q->orderBy('r.id')->getQuery()->getResult();\n"))
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Infrastructure/Persistence/Doctrine/DoctrineOrderSummaries.php", "                ORDER BY o.placed_at DESC\n")))
        self.assertEqual([], self.restricted_in_repo("src/Order/Infrastructure/Persistence/Doctrine/DoctrineOrderSummaries.php", "                ORDER BY o.placed_at DESC, o.id\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Infrastructure/Persistence/Doctrine/DoctrineOrderSummaries.php", "JSON_AGG(reference ORDER BY id)\n"))
        finder = "src/Design/Infrastructure/Persistence/Doctrine/DoctrineDesignCollectionRepository.php"
        self.assertEqual(1, len(self.restricted_in_repo(finder, "        return $this->scope->findBy(DesignCollection::class, orderBy: ['name' => 'ASC']);\n")))
        self.assertEqual(1, len(self.restricted_in_repo(finder, "        return $this->scope->findBy(DesignCollection::class, ['type' => $type], ['name' => 'ASC']);\n")))
        self.assertEqual([], self.restricted_in_repo(finder, "        return $this->scope->findBy(DesignCollection::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);\n"))
        self.assertEqual([], self.restricted_in_repo(finder, "        return $this->scope->findBy(DesignCollection::class, ['type' => $type], ['name' => 'ASC', 'id' => 'ASC']);\n"))
        self.assertEqual([], self.restricted_in_repo(finder, "        return $this->scope->findBy(Restock::class, ['supplierOrderId' => $id]);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Planning/Application/RestockView.php", "BusinessTime::day($restock->orderBy($days)),\n"))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "ORDER BY" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))

    def test_a_repeated_row_grid_has_no_content_sized_track(self):
        path = "assets/vue/components/purchasing/NewRows.vue"
        grid = ".a__line {\n    display: grid;\n    grid-template-columns: %s;\n}\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, grid % "6.5rem auto")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "<style scoped>\n.a__row--x { grid-template-columns: 1fr max-content; }\n</style>")))
        self.assertEqual(1, len(self.restricted_in_repo(path, grid % "minmax(7rem, 1fr) fit-content(8rem)")))
        self.assertEqual([], self.restricted_in_repo(path, grid % "1.5rem 6.5rem minmax(7rem, 1fr) 9.5rem 2rem"))
        self.assertEqual([], self.restricted_in_repo(path, grid % "repeat(auto-fill, minmax(10rem, 1fr))"))
        self.assertEqual([], self.restricted_in_repo(path, ".a__rows { grid-template-columns: 1fr auto; }\n"))
        self.assertEqual([], self.restricted_in_repo(path, ".a__grid { grid-template-columns: 1fr auto; }\n"))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "grid-template-columns" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))

    def test_an_action_is_a_button_not_an_option_of_a_select(self):
        path = "assets/vue/components/purchasing/NewRows.vue"
        self.assertEqual(1, len(self.restricted_in_repo(path, "    { value: NEW_GROUP, label: t('x') },\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "const options = [{ value: '__create__', label }];\n")))
        self.assertEqual(1, len(self.restricted_in_repo("assets/vue/composables/useThing.ts", "{ value: ADD_ONE, label: 'x' }\n")))
        self.assertEqual([], self.restricted_in_repo(path, "    { value: ANY, label: t('x') },\n"))
        self.assertEqual([], self.restricted_in_repo(path, "    { value: '__all__', label: t('x') },\n"))
        self.assertEqual([], self.restricted_in_repo("assets/vue/components/products/PriceHistory.vue", "const NEW = '__new__';\n"))
        self.assertEqual(1, len(self.restricted_in_repo("assets/vue/components/ui/CreatableSelect.vue", "[{ value: CREATE, label: props.createLabel }]\n")))

    def test_a_domain_check_the_caller_must_remember_is_refused(self):
        public = "    public function assertRemovable(): void\n    {\n    }\n"
        private = "    private function assertRemovable(): void\n    {\n    }\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Sales/Domain/SalesChannel.php", public)))
        self.assertEqual(1, len(self.restricted_in_repo("src/Event/Domain/EventScheduler.php", "    public function ensureFree(DateRange $period): void\n")))
        self.assertEqual([], self.restricted_in_repo("src/Sales/Domain/SalesChannel.php", private))
        self.assertEqual([], self.restricted_in_repo("src/Design/Domain/Rendition.php", "    public function assertFormatChosen(): void\n"))
        self.assertEqual([], self.restricted_in_repo("src/Sales/Application/DeleteChannel/DeleteChannelHandler.php", public))

    def test_a_stored_shape_in_the_domain_is_a_value_object_or_a_doctrine_type(self):
        path = "src/Planning/Domain/Release.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "    /** @var list<array{label: string, days: int}> */\n    private array $steps = [];\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "    /** @var array<array{label: string}> */\n    private array $steps = [];\n")))
        self.assertEqual([], self.restricted_in_repo(path, "    /** @var list<PlannedStep> */\n    private array $steps = [];\n"))
        self.assertEqual([], self.restricted_in_repo(path, "    /**\n     * @return list<array{label: string}>\n     */\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Domain/RecordedFigures.php", "    /** @var list<array{label: string, amount: int}> */\n"))
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Domain/Order.php", "    /** @var list<array{label: string, amount: int}> */\n")))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Infrastructure/Persistence/Doctrine/Type/ChannelRatesType.php", "    /** @var list<array{label: string}>|null $decoded */\n"))

    def test_a_domain_method_does_not_take_a_nullable_parameter_only_to_throw_on_it(self):
        path = "src/Planning/Domain/Release.php"
        nullable = "    public function releaseDay(?EventDays $days): \\DateTimeImmutable\n    {\n        if (null === $days) {\n            throw new DayOrEventMissing();\n        }\n\n        return $days->start;\n    }\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, nullable)))
        self.assertEqual(1, len(self.restricted_in_repo(path, nullable.replace("?EventDays", "EventDays|null"))))
        self.assertEqual([], self.restricted_in_repo(path, nullable.replace("?EventDays", "EventDays")))
        self.assertEqual([], self.restricted_in_repo(path, nullable.replace("if (null === $days)", "if (null === $other)")))
        self.assertEqual([], self.restricted_in_repo(path, "    public function a(?Ulid $id): void\n    {\n    }\n\n    public function b(): void\n    {\n        if (null === $id) {\n            throw new X();\n        }\n    }\n"))
        self.assertEqual([], self.restricted_in_repo("src/Planning/Application/PlanRestock/PlanRestockHandler.php", nullable))

    def test_a_domain_entity_does_not_expose_a_static_normalizer(self):
        path = "src/Identity/Domain/User.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "    public static function normalizeEmail(string $email): string\n")))
        self.assertEqual([], self.restricted_in_repo(path, "    public static function join(string $accountId, Email $email): self\n"))
        self.assertEqual([], self.restricted_in_repo("src/Identity/Domain/Email.php", "    public static function of(string $address): self\n"))
        self.assertEqual(1, len(self.restricted_in_repo("src/Product/Domain/Category.php", "    public static function normalizedCode(string $code): string\n")))

    def test_a_channel_a_design_and_a_supplier_order_are_removed_through_their_removal_service(self):
        self.assertEqual(1, len(self.restricted_in_repo("src/Sales/Application/DeleteChannel/DeleteChannelHandler.php", "$this->channels->remove($channel);\n")))
        self.assertEqual(1, len(self.restricted_in_repo("src/Design/Application/DeleteDesign/DeleteDesignHandler.php", "$this->designs->remove($design);\n")))
        self.assertEqual(1, len(self.restricted_in_repo("src/Purchasing/Application/DeleteSupplierOrder/DeleteSupplierOrderHandler.php", "$this->orders->remove($order);\n")))
        self.assertEqual([], self.restricted_in_repo("src/Sales/Application/DeleteChannel/DeleteChannelHandler.php", "$this->removal->remove($channel);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Purchasing/Application/MergeSupplierOrders/MergeSupplierOrdersHandler.php", "$this->orders->remove($absorbed);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Application/OrderDeletion.php", "$this->orders->remove($order);\n"))

    def test_a_zero_cost_is_never_read_as_an_unknown_one_in_the_domain(self):
        path = "src/Order/Domain/OrderLine.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "return $this->cost->isZero();\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "return $line->cost()->isZero();\n")))
        self.assertEqual([], self.restricted_in_repo(path, "return null === $this->costCents;\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Domain/Order.php", "if ($unitCost->isZero()) {\n"))
        self.assertEqual([], self.restricted_in_repo("src/Order/Application/MissingCosts.php", "$line->cost()->isZero();\n"))

    def test_a_use_case_reads_through_a_sql_port_not_by_loading_a_whole_repository(self):
        call = "foreach ($this->products->all() as $product) {}\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Integration/Application/PublishCatalogue/PublishCatalogueHandler.php", call)))
        self.assertEqual(1, len(self.restricted_in_repo("src/Stock/Application/GetStockSheet/NewHandler.php", "$this->stock->findAll();\n")))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Application/GetStockSheet/GetStockSheetHandler.php", call))
        self.assertEqual([], self.restricted_in_repo("src/Product/Infrastructure/Persistence/Doctrine/DoctrineProductRepository.php", call))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Application/PublishCatalogue/PublishCatalogueHandler.php", "$this->catalogue->pricedOn($channel);\n"))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "findAll" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) for path in entry["allow"]))

    def test_a_use_case_does_not_ask_a_repository_once_per_item_of_a_loop(self):
        path = "src/Stock/Application/NewHandler.php"
        loop = "foreach ($ids as $id) {\n    $product = $this->products->get($id);\n}\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, loop)))
        self.assertEqual(1, len(self.restricted_in_repo(path, "$items = array_map(fn (Ulid $id): Product => $this->products->find($id), $ids);\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "$items = array_map(function (Ulid $id) {\n    return $this->products->count($id);\n}, $ids);\n")))
        self.assertEqual([], self.restricted_in_repo(path, "foreach ($this->products->findByIds($ids) as $product) {\n    $names[] = $product->name();\n}\n"))
        self.assertEqual([], self.restricted_in_repo(path, "foreach ($ids as $id) {\n    $names[] = $id;\n}\n$product = $this->products->get($id);\n"))
        self.assertEqual([], self.restricted_in_repo(path, "$names = array_map(static fn (Product $product): string => $product->name(), $this->products->findByIds($ids));\n"))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Application/SaleStock.php", loop))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Infrastructure/Persistence/Doctrine/DoctrineStockRepository.php", loop.replace("$this->products", "$this->scope")))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "array_map" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) for path in entry["allow"]))

    def test_a_test_does_not_assume_the_order_of_a_repository_result(self):
        path = "tests/Functional/Event/Application/EventUseCasesTest.php"
        ordered = "self::assertSame(['a', 'b'], array_keys($events->findByIds([$a, $b])));\n"
        canonical = "self::assertEqualsCanonicalizing(['a', 'b'], array_keys($events->findByIds([$a, $b])));\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, ordered)))
        self.assertEqual(1, len(self.restricted_in_repo(path, "self::assertSame(['a'], array_keys($products->all()));\n")))
        self.assertEqual([], self.restricted_in_repo(path, canonical))
        self.assertEqual([], self.restricted_in_repo(path, "self::assertSame(['/api/a'], array_keys($preloaded));\n"))

    def test_a_fake_with_state_implements_reset_interface(self):
        path = "src/Integration/Infrastructure/Connector/Website/FakeWebsiteGateway.php"
        stateful = "final class FakeWebsiteGateway implements WebsiteGateway\n{\n    private int $calls = 0;\n}\n"
        resettable = "final class FakeWebsiteGateway implements WebsiteGateway, ResetInterface\n{\n    private int $calls = 0;\n}\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, stateful)))
        self.assertEqual([], self.restricted_in_repo(path, resettable))
        self.assertEqual([], self.restricted_in_repo(path, "final class FakeWebsiteGateway implements WebsiteGateway\n{\n    private readonly string $fixture;\n    public const string HOST = 'x';\n}\n"))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Infrastructure/Connector/Website/WebsiteApiGateway.php", stateful))

    def test_a_connector_sends_its_requests_through_its_http_class(self):
        call = "return $this->client->request('GET', $url);\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Integration/Infrastructure/Connector/Etsy/EtsyListingsApi.php", call)))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Infrastructure/Connector/Etsy/EtsyHttp.php", call))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Infrastructure/Connector/Etsy/EtsyListingsApi.php", "return $this->http->get($app, $token, $url);\n"))
        self.assertEqual([], self.restricted_in_repo("tests/Support/FakeGateway.php", call))

    def test_a_paginated_table_says_when_its_load_failed(self):
        path = "assets/vue/components/notes/NoteList.vue"
        bare = '<DataTable remember-page dense v-else :items="notes">\n</DataTable>\n'
        guarded = '<DataTable remember-page :error="error" :items="notes" @retry="emit(\'retry\')">\n</DataTable>\n'
        self.assertEqual(1, len(self.restricted_in_repo(path, bare)))
        self.assertEqual([], self.restricted_in_repo(path, guarded))
        self.assertEqual([], self.restricted_in_repo(path, "<DataTable fit dense>\n</DataTable>\n"))
        self.assertEqual([], self.restricted_in_repo("assets/vue/components/orders/OrderLines.vue", bare))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if "DataTable" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) for path in entry["allow"]))

    def test_a_modal_holding_a_form_passes_its_dirty_state(self):
        path = "assets/vue/pages/NotesPage.vue"
        bare = '<BaseModal v-model:open="noteOpen" :title="t(\'note\')">\n    <NoteForm v-model:dirty="dirty.noteOpen" />\n</BaseModal>\n'
        guarded = bare.replace('v-model:open="noteOpen"', 'v-model:open="noteOpen" :dirty="dirty.noteOpen"')
        self.assertEqual(1, len(self.restricted_in_repo(path, bare)))
        self.assertEqual([], self.restricted_in_repo(path, guarded))
        self.assertEqual([], self.restricted_in_repo("assets/vue/pages/SupplierOrdersPage.vue", bare))
        self.assertEqual([], self.restricted_in_repo(path, '<BaseModal v-model:open="listOpen">\n    <StockHistory />\n</BaseModal>\n'))
        wrapped = '<BaseModal v-model:open="categoriesOpen" :title="t(\'types\')">\n    <Transition>\n        <div>\n            <TypeForm />\n        </div>\n    </Transition>\n</BaseModal>\n'
        self.assertEqual(1, len(self.restricted_in_repo(path, wrapped)))
        self.assertEqual([], self.restricted_in_repo(path, wrapped.replace('v-model:open="categoriesOpen"', 'v-model:open="categoriesOpen" :dirty="dirty"')))
        self.assertEqual(1, len(self.restricted_in_repo(path, wrapped.replace('TypeForm', 'SupplierManager'))))
        self.assertEqual([], self.restricted_in_repo(path, '<BaseModal v-model:open="a"><Plain /></BaseModal>\n<BaseModal v-model:open="b" :dirty="d"><NoteForm /></BaseModal>\n'))

    def test_a_repository_reads_through_the_workspace_scope(self):
        find = "return $this->entityManager->find(Product::class, $id);\n"
        path = "src/Product/Infrastructure/Persistence/Doctrine/DoctrineProductRepository.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, find)))
        self.assertEqual(1, len(self.restricted_in_repo(path, "$this->entityManager->createQueryBuilder()->select('p');\n")))
        self.assertEqual([], self.restricted_in_repo(path, "return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('p'), 'p');\n"))
        self.assertEqual([], self.restricted_in_repo(path, "return $this->scope->findOneBy(Product::class, ['id' => $id]);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Identity/Infrastructure/Persistence/Doctrine/DoctrineUserRepository.php", find))

    def test_every_repository_file_references_the_workspace_scope(self):
        path = "src/Stock/Infrastructure/Persistence/Doctrine/DoctrineStockRepository.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "final class DoctrineStockRepository\n{\n}\n")))
        self.assertEqual([], self.restricted_in_repo(path, "final class DoctrineStockRepository\n{\n    private WorkspaceScope $scope;\n}\n"))
        self.assertEqual([], self.restricted_in_repo("src/Identity/Infrastructure/Persistence/Doctrine/DoctrineUserRepository.php", "final class DoctrineUserRepository\n{\n}\n"))

    def test_an_order_is_created_only_by_order_placement(self):
        handler = "src/Order/Application/PlaceOrder/PlaceOrderHandler.php"
        for call in ("Order::place($reference, $workspace);", "Order::placeOn($reference, $channel);", "Order::imported($reference, $workspace);", "$this->references->next(ReferenceKind::Order, $subject);"):
            self.assertEqual(1, len(self.restricted_in_repo(handler, call + "\n")), call)
            self.assertEqual([], self.restricted_in_repo("src/Order/Application/OrderPlacement.php", call + "\n"), call)
        self.assertEqual([], self.restricted_in_repo("src/Reference/Infrastructure/Persistence/Doctrine/DoctrineOrderReferences.php", "return ReferenceKind::Order;\n"))
        self.assertEqual([], self.restricted_in_repo("src/Purchasing/Application/PlaceSupplierOrder/PlaceSupplierOrderHandler.php", "SupplierOrder::place($reference, $supplier);\n$this->references->next(ReferenceKind::SupplierOrder, $subject);\n"))
        self.assertEqual([], self.restricted_in_repo("tests/Unit/Order/Domain/OrderTest.php", "Order::place('CMD-1', $workspace);\n"))

    def test_a_date_from_a_request_is_parsed_in_the_business_zone(self):
        call = "return new \\DateTimeImmutable($this->startDate);\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Event/Presentation/Api/EventPayload.php", call)))
        self.assertEqual(1, len(self.restricted_in_repo("src/Discount/Application/DiscountRuleParts.php", call)))
        self.assertEqual([], self.restricted_in_repo("src/Event/Presentation/Api/EventPayload.php", "return BusinessTime::at($this->startDate);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Domain/DateRange.php", call))

    def test_a_date_is_validated_by_a_calendar_constraint_not_a_regex(self):
        regex = "#[Assert\\Regex('/^\\d{4}-\\d{2}-\\d{2}$/', message: 'date.invalid')]\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Presentation/Api/OrderPayload.php", regex)))
        self.assertEqual([], self.restricted_in_repo("src/Order/Presentation/Api/OrderPayload.php", "#[Assert\\Date(message: 'date.invalid')]\n"))
        self.assertEqual([], self.restricted_in_repo("src/Product/Presentation/Api/CategoryPayload.php", "#[Assert\\Regex(pattern: '/^#[0-9a-fA-F]{6}$/', message: 'x')]\n"))

    def test_only_the_transaction_classes_flush(self):
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", "$this->entityManager->flush();\n")))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Infrastructure/Persistence/Doctrine/DoctrineTransaction.php", "$this->entityManager->flush();\n"))
        self.assertEqual([], self.restricted_in_repo("tests/Support/ActsAsUser.php", "$entityManager->flush();\n"))

    def test_only_the_listeners_and_atomic_change_drive_the_database_transaction(self):
        for call in ("$connection->beginTransaction();", "$this->connection->rollBack();", "$this->entityManager->wrapInTransaction($change);", "$this->connection->commit();"):
            self.assertEqual(1, len(self.restricted_in_repo("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", call + "\n")), call)
            self.assertEqual([], self.restricted_in_repo("src/Shared/Infrastructure/Persistence/Doctrine/RequestTransaction.php", call + "\n"), call)
        self.assertEqual([], self.restricted_in_repo("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", "$this->transaction->saveChanges();\n"))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Infrastructure/Persistence/Doctrine/DoctrineAtomicChange.php", "$this->entityManager->wrapInTransaction($change);\n"))

    def test_an_invitation_never_finds_a_workspace_by_its_free_text_name(self):
        path = "src/Identity/Application/SignIn/SignInHandler.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "return $this->workspaces->findByName($invited);\n")))
        self.assertEqual([], self.restricted_in_repo(path, "return $this->workspaces->findInvitedByName($invited);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Infrastructure/Connector/Etsy/ShowEtsyReceiptCommand.php", "$this->workspaces->findByName($workspace);\n"))

    def test_a_controller_reads_its_body_through_a_dto(self):
        path = "src/Design/Presentation/Api/DeclineDesignController.php"
        for read in ("$request->getPayload()->get('formatId');", "$request->toArray();", "$request->request->get('formatId');", "json_decode($request->getContent(), true);"):
            self.assertEqual(1, len(self.restricted_in_repo(path, read + "\n")), read)
        self.assertEqual([], self.restricted_in_repo(path, "#[MapRequestPayload] DeclineDesignPayload $payload\n"))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Presentation/Api/RefreshAfterWrite.php", "json_decode($header, true);\n"))
        self.assertEqual([], self.restricted_in_repo("src/Reporting/Presentation/Api/GetStockPotentialController.php", "$getStockPotential()->toArray();\n"))

    def test_a_controller_never_casts_a_payload_value(self):
        path = "src/Design/Presentation/Api/WorkOnDesignController.php"
        for cast in ("(bool) $payload->current;", "(int) $payload->price;"):
            self.assertEqual(1, len(self.restricted_in_repo(path, cast + "\n")), cast)
        self.assertEqual([], self.restricted_in_repo(path, "true === $payload->current;\n"))
        self.assertEqual([], self.restricted_in_repo("src/Product/Application/Foo/FooHandler.php", "(int) $price;\n"))

    def test_a_file_reading_the_email_of_a_sign_in_reads_whether_it_is_verified(self):
        for path in ("src/Identity/Application/SignIn/SignInHandler.php", "src/Identity/Infrastructure/Security/Accounts/AccountsAuthenticator.php"):
            self.assertEqual(1, len(self.restricted_in_repo(path, "$this->users->findByEmail($signIn->command->email);\n")), path)
            self.assertEqual([], self.restricted_in_repo(path, "$this->users->findByEmail($command->email);\n$command->emailVerified;\n"), path)
        self.assertEqual([], self.restricted_in_repo("src/Identity/Infrastructure/Security/SecurityUser.php", "'email' => $this->email,\n"))

    def test_a_repository_method_that_finds_then_persists_needs_a_unique_index(self):
        method = "public function for(Product $product): Item\n    {\n        $item = $this->find($product);\n        if (null === $item) {\n            $this->entityManager->persist($item = Item::open($product));\n        }\n\n        return $item;\n    }\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Shop/Infrastructure/Persistence/Doctrine/DoctrineItemRepository.php", method)))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Infrastructure/Persistence/Doctrine/DoctrineStockRepository.php", method))
        separate = "public function of(Ulid $id): ?Item\n    {\n        return $this->find($id);\n    }\n\n    public function add(Item $item): void\n    {\n        $this->entityManager->persist($item);\n    }\n"
        self.assertEqual([], self.restricted_in_repo("src/Shop/Infrastructure/Persistence/Doctrine/DoctrineItemRepository.php", separate))
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        entry = next(entry for entry in config["restricted"] if entry.get("perMethod") and "persist" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))

    def test_only_the_workspace_lock_takes_a_database_lock(self):
        for call in ("$connection->fetchOne('SELECT pg_advisory_xact_lock(1)');", "$query->setLockMode(LockMode::PESSIMISTIC_WRITE);", "'SELECT id FROM stock_item FOR UPDATE'"):
            self.assertEqual(1, len(self.restricted_in_repo("src/Stock/Application/Restock/RestockHandler.php", call + "\n")), call)
            self.assertEqual([], self.restricted_in_repo("src/Shared/Infrastructure/Persistence/Doctrine/WorkspaceLock.php", call + "\n"), call)

    def test_raw_sql_writes_stay_in_the_listed_files(self):
        call = "$this->connection->executeStatement('DELETE FROM stock_item');\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Stock/Application/Restock/RestockHandler.php", call)))
        self.assertEqual([], self.restricted_in_repo("src/Product/Infrastructure/Persistence/Doctrine/DoctrineVariantRelabelling.php", call))
        self.assertEqual([], self.restricted_in_repo("src/Stock/Application/Restock/RestockHandler.php", "$this->connection->fetchOne('SELECT 1');\n"))
        self.assertEqual([], self.restricted_in_repo("tests/Support/ActsAsUser.php", call))
        entry = next(entry for entry in json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))["restricted"] if "executeStatement" in entry["pattern"])
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))

    def test_a_handler_of_a_route_with_its_own_transaction_writes_through_atomic_change(self):
        path = "src/Integration/Application/ImportSales/ImportSalesHandler.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "public function __invoke(string $service): ImportReport\n{\n    return $this->import($service);\n}\n")))
        self.assertEqual([], self.restricted_in_repo(path, "public function __invoke(string $service): ImportReport\n{\n    return $this->atomically->apply(fn () => $this->import($service));\n}\n"))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Application/PublishReferences/PublishReferencesHandler.php", "public function __invoke(string $service): PublishedReferences\n{\n}\n"))

    def test_a_destructive_confirmation_names_a_deletion(self):
        deleting = "<ConfirmButton\n    destructive\n    :label=\"t('orders.detail.delete')\"\n    @confirm=\"onDelete\"\n/>\n"
        refunding = "<ConfirmButton\n    destructive\n    :label=\"t('orders.detail.refund')\"\n    @confirm=\"onRefund\"\n/>\n"
        plain = "<ConfirmButton :label=\"t('orders.detail.refund')\" @confirm=\"onRefund\" />\n"
        path = "assets/vue/pages/OrderDetailPage.vue"
        self.assertEqual([], self.restricted_in_repo(path, deleting))
        self.assertEqual(1, len(self.restricted_in_repo(path, refunding)))
        self.assertEqual([], self.restricted_in_repo(path, plain))
        self.assertEqual([], self.restricted_in_repo(path, plain + deleting + plain))

    def dialog_wording(self, language_values):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for language, values in language_values.items():
                target = root / "assets/vue/i18n" / language / "ui.json"
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_text(json.dumps(values), encoding="utf-8")
            return list(rules_local.PER_REPO["dialog-wording"](str(root), [], {}))

    def test_a_dialog_wording_that_says_ok_or_asks_are_you_sure_is_rejected(self):
        self.assertEqual(1, len(self.dialog_wording({"fr": {"confirm": {"action": " Confirmer ? "}}})))
        self.assertEqual(1, len(self.dialog_wording({"en": {"count": {"ok": "OK"}}})))
        self.assertEqual(1, len(self.dialog_wording({"fr": {"a": "Êtes-vous sûr de supprimer ?"}})))
        self.assertEqual(1, len(self.dialog_wording({"en": {"a": "Are you sure you want to delete it?"}})))

    def test_a_dialog_wording_with_a_verb_and_an_object_is_accepted(self):
        self.assertEqual([], self.dialog_wording({"fr": {"a": "Supprimer la commande", "b": "Conforme"}, "en": {"a": "Delete the order", "b": "Matches"}}))

    def params(self, text, limits=None):
        files = [("src/Shop/Application/Service.php", text)]
        return [why for _, _, why in rules_local.PER_REPO["params"](".", files, {"paramLimits": limits or {}})]

    def test_too_many_injected_services_are_rejected(self):
        eight = ", ".join("private Dependency $d%d" % number for number in range(8))
        seven = ", ".join("private readonly Dependency $d%d" % number for number in range(7))
        self.assertEqual(1, len(self.params("public function __construct(%s) {}" % eight)))
        self.assertEqual([], self.params("public function __construct(%s) {}" % seven))

    def test_read_models_may_carry_many_fields(self):
        fields = ", ".join("public readonly string $f%d" % number for number in range(12))
        self.assertEqual([], self.params("public function __construct(%s) {}" % fields))

    def test_long_parameter_lists_are_rejected(self):
        eight = ", ".join("?int $p%d = null" % number for number in range(8))
        self.assertEqual(1, len(self.params("public static function imported(%s): self {}" % eight)))

    def test_parameter_limits_are_ratchets(self):
        eight = ", ".join("int $p%d" % number for number in range(8))
        method = "public function place(%s): void {}" % eight
        key = "src/Shop/Application/Service.php::place"
        self.assertEqual([], self.params(method, {key: 8}))
        self.assertEqual(1, len(self.params(method, {key: 9})))
        self.assertEqual(1, len(self.params("public function place(int $a): void {}", {key: 8})))
        self.assertEqual(1, len(self.params(method, {"src/Shop/Application/Gone.php::place": 8, key: 8})))

    def public_methods(self, count, path="src/Shop/Application/Service.php", limits=None):
        body = "".join("    public function m%d(): void {}\n" % number for number in range(count))
        text = "final class Service\n{\n    public function __construct() {}\n%s}\n" % body
        return self.repo("public-methods", [(path, text)], {"publicMethodLimits": limits or {}})

    def test_a_service_with_more_than_five_public_methods_is_rejected(self):
        self.assertEqual(1, len(self.public_methods(6)))
        self.assertEqual([], self.public_methods(5))

    def test_handlers_and_other_layers_are_not_counted(self):
        self.assertEqual([], self.public_methods(6, "src/Shop/Application/Place/PlaceHandler.php"))
        self.assertEqual([], self.public_methods(6, "src/Shop/Domain/Order.php"))
        invoked = "final class Service\n{\n    public function __invoke(): void {}\n}\n"
        self.assertEqual([], self.repo("public-methods", [("src/Shop/Application/Service.php", invoked)], {}))

    def test_public_method_limits_are_ratchets(self):
        path = "src/Shop/Application/Service.php"
        self.assertEqual([], self.public_methods(7, limits={path: {"max": 7, "reason": "frozen"}}))
        self.assertEqual(1, len(self.public_methods(8, limits={path: {"max": 7, "reason": "frozen"}})))
        self.assertEqual(1, len(self.public_methods(5, limits={path: {"max": 7, "reason": "frozen"}})))
        self.assertEqual(1, len(self.public_methods(6, limits={"src/Shop/Application/Gone.php": {"max": 6, "reason": "x"}, path: {"max": 6, "reason": "x"}})))

    def test_no_frozen_public_method_limit_goes_without_a_reason(self):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        self.assertTrue(all(entry["reason"] for entry in config["publicMethodLimits"].values()))
        self.assertNotIn("src/Stock/Application/SaleStock.php", config["publicMethodLimits"])

    def ports(self, methods, path="src/Integration/Infrastructure/Connector/Etsy/EtsyGateway.php"):
        body = "".join("    public function m%d(int $a): void;\n" % number for number in range(methods))
        return list(rules_local.PER_REPO["port-size"](".", [(path, "<?php\ninterface EtsyGateway\n{\n%s}\n" % body)], {}))

    def test_connector_ports_are_capped_at_six_methods(self):
        self.assertEqual(1, len(self.ports(7)))
        self.assertEqual([], self.ports(6))
        self.assertEqual([], self.ports(9, "src/Integration/Application/Wide.php"))

    def test_classes_in_connectors_are_not_ports(self):
        files = [("src/Integration/Infrastructure/Connector/Etsy/Wide.php", "<?php\nfinal class Wide\n{\n" + "    public function m(): void {}\n" * 9 + "}\n")]
        self.assertEqual([], list(rules_local.PER_REPO["port-size"](".", files, {})))

    def sizes(self, files, limits=None, scripts=None):
        with tempfile.TemporaryDirectory() as directory:
            for path, content in (scripts or {}).items():
                (Path(directory) / path).parent.mkdir(parents=True, exist_ok=True)
                (Path(directory) / path).write_text(content, encoding="utf-8")
            return [why for _, _, why in rules_local.PER_REPO["file-size"](directory, files, {"fileLimits": limits or {}})]

    def test_a_file_under_tests_above_300_lines_is_rejected(self):
        self.assertEqual(1, len(self.sizes([("tests/Unit/BigTest.php", "x\n" * 301)])))
        self.assertEqual([], self.sizes([("tests/Unit/SmallTest.php", "x\n" * 300)]))
        self.assertEqual(1, len(self.sizes([], scripts={"tests/test_big.py": "x\n" * 301})))
        self.assertEqual([], self.sizes([], scripts={"tests/test_small.py": "x\n" * 300}))

    def test_a_frozen_test_file_only_shrinks_and_leaves_the_ratchet_within_the_limit(self):
        path = "tests/Unit/BigTest.php"
        self.assertEqual([], self.sizes([(path, "x\n" * 400)], {path: 400}))
        self.assertIn("lower its fileLimits entry", self.sizes([(path, "x\n" * 400)], {path: 420})[0])
        self.assertIn("remove its fileLimits entry", self.sizes([(path, "x\n" * 300)], {path: 300})[0])
        self.assertIn("remove its fileLimits entry", self.sizes([(path, "x\n" * 200)], {path: 420})[0])
        script = {"tests/test_big.py": "x\n" * 400}
        self.assertEqual([], self.sizes([], {"tests/test_big.py": 400}, script))
        self.assertIn("lower its fileLimits entry", self.sizes([], {"tests/test_big.py": 420}, script)[0])

    def test_files_above_the_default_size_are_rejected(self):
        self.assertEqual(1, len(self.sizes([("assets/vue/pages/Big.vue", "x\n" * 251)])))
        self.assertEqual([], self.sizes([("assets/vue/pages/Small.vue", "x\n" * 250)]))

    def test_a_handler_above_120_lines_is_rejected(self):
        folder = "src/Reporting/Application/Analysis/"
        self.assertEqual(1, len(self.sizes([(folder + "GetBigHandler.php", "x\n" * 121)])))
        self.assertEqual([], self.sizes([(folder + "GetBigHandler.php", "x\n" * 120)]))
        self.assertEqual([], self.sizes([(folder + "BigService.php", "x\n" * 121)]))
        self.assertEqual([], self.sizes([(folder + "GetBigHandler.php", "x\n" * 137)], {folder + "GetBigHandler.php": 137}))

    def test_size_limits_follow_the_file_down(self):
        big = [("assets/vue/pages/Big.vue", "x\n" * 300)]
        self.assertEqual([], self.sizes(big, {"assets/vue/pages/Big.vue": 300}))
        self.assertEqual(1, len(self.sizes(big, {"assets/vue/pages/Big.vue": 320})))


    def test_a_typescript_file_above_the_default_size_is_rejected(self):
        self.assertEqual(1, len(self.sizes([("assets/vue/composables/big.ts", "x\n" * 151)])))
        self.assertEqual([], self.sizes([("assets/vue/composables/small.ts", "x\n" * 150)]))

    def claude_guides(self, claude, guides, limit=20000):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / "docs" / "guides").mkdir(parents=True)
            (root / "CLAUDE.md").write_text(claude, encoding="utf-8")
            for name in guides:
                (root / "docs" / "guides" / name).write_text("# guide\n", encoding="utf-8")
            return [(path, why) for path, _, why in rules_local.PER_REPO["claude-guide"](tmp, [], {"claudeMdMaxBytes": limit})]

    def test_claude_md_within_its_limit_with_every_guide_linked_passes(self):
        self.assertEqual([], self.claude_guides("x" * 20000 + " docs/guides/a.md", ["a.md"], 20017))
        self.assertEqual([], self.claude_guides("short", []))

    def test_claude_md_above_its_limit_is_rejected(self):
        self.assertEqual(["CLAUDE.md"], [path for path, _ in self.claude_guides("é" * 10001, [])])

    def test_a_guide_not_linked_from_claude_md_is_rejected(self):
        self.assertEqual(["docs/guides/b.md"], [path for path, _ in self.claude_guides("[a](docs/guides/a.md)", ["a.md", "b.md"])])

    def converted(self, paths):
        files = [(path, "") for path in paths]
        return [path for path, _, _ in rules_local.PER_REPO["converted-folder"](".", files, {})]

    def test_a_new_js_file_in_a_converted_folder_is_rejected(self):
        folder = "assets/vue/composables/"
        self.assertEqual([folder + "new.js"], self.converted([folder + "cents.ts", folder + "new.js"]))
        self.assertEqual([folder + "new.test.js"], self.converted([folder + "cents.ts", folder + "new.test.js"]))
        self.assertEqual([], self.converted([folder + "cents.ts", folder + "cents.test.ts"]))
        self.assertEqual([], self.converted(["assets/vue/pages/new.js", folder + "cents.ts"]))

    def typed_pages(self, files):
        return [path for path, _, _ in rules_local.PER_REPO["typed-pages"](".", files, {})]

    def test_a_page_without_typescript_is_rejected(self):
        page = "assets/vue/pages/OrdersPage.vue"
        self.assertEqual([page], self.typed_pages([(page, "<script setup>\nconst a = 1;\n</script>\n")]))

    def test_a_typed_page_and_a_component_outside_the_pages_pass(self):
        self.assertEqual([], self.typed_pages([("assets/vue/pages/OrdersPage.vue", '<script setup lang="ts">\nconst a = 1;\n</script>\n')]))
        self.assertEqual([], self.typed_pages([("assets/vue/components/orders/OrderList.vue", "<script setup>\nconst a = 1;\n</script>\n")]))

    def test_variants_are_not_compared_strictly(self):
        self.assertEqual(1, len(self.scan("variant-equality", "src/Order/Domain/OrderLine.php", "return $this->variant === $variant;\n")))
        self.assertEqual(1, len(self.scan("variant-equality", "src/Stock/Application/ProductStock.php", "fn (StockItem $item): bool => $item->variant() !== $line->variant;\n")))
        self.assertEqual([], self.scan("variant-equality", "src/Order/Domain/OrderLine.php", "if (null === $variant) {\n"))
        self.assertEqual([], self.scan("variant-equality", "src/Order/Domain/OrderLine.php", "return VariantLabel::same($this->variant, $variant);\n"))

    def bare(self, text, limits):
        files = [("src/Stock/Domain/StockItem.php", text)]
        return [why for _, _, why in rules_local.PER_REPO["bare-strings"](".", files, {"bareStrings": limits})]

    def test_bare_string_counts_are_ratchets(self):
        text = "public function isFor(Ulid $id, ?string $variant): bool {}\npublic function open(string $variant): void {}\n"
        self.assertEqual([], self.bare(text, {"variant": 2}))
        self.assertEqual(1, len(self.bare(text, {"variant": 1})))
        self.assertEqual(1, len(self.bare(text, {"variant": 3})))

    def spacing(self, css, limits=None, path="assets/vue/components/a/A.vue"):
        text = css if path.endswith(".css") else "<template><div /></template>\n<style scoped>\n%s</style>\n" % css
        return [why for _, _, why in rules_local.PER_REPO["spacing-scale"](".", [(path, text)], {"spacingScale": limits or {}})]

    def test_spacing_uses_the_scale_tokens(self):
        self.assertEqual(1, len(self.spacing(".a { padding: 0.4375rem; }\n")))
        self.assertEqual(1, len(self.spacing(".a { margin: 0 var(--space-2) 0.5rem; }\n")))
        self.assertEqual(1, len(self.spacing(".a { gap: 8px; }\n")))
        self.assertEqual(1, len(self.spacing(".a { bottom: calc(2.375rem + var(--space-2)); }\n")))
        self.assertEqual(1, len(self.spacing(".a { padding-block: 1.5vh; }\n", path="assets/styles/base.css")))
        for allowed in ("padding: var(--space-2) 0;", "margin: 0 auto;", "padding: 50%;", "margin-left: calc(-1 * var(--space-2));", "border-top: 0.0625rem solid red;", "padding: 0.0625rem;", "gap: 0.125rem var(--space-1);", "font-size: 0.875rem;", "width: 6rem;", "text-align: left;"):
            self.assertEqual([], self.spacing(".a { %s }\n" % allowed), allowed)

    def test_spacing_tokens_stay_on_the_scale(self):
        self.assertEqual(1, len(self.spacing(":root { --space-9: 5rem; }\n", path="assets/styles/tokens.css")))
        self.assertEqual([], self.spacing(":root { --space-6: 2rem; --space-7: 3rem; --space-8: 4rem; }\n", path="assets/styles/tokens.css"))

    def test_spacing_offenders_are_a_ratchet(self):
        css = ".a { padding: 0.4375rem; }\n.b { margin: 5px; }\n"
        path = "assets/vue/components/a/A.vue"
        self.assertEqual([], self.spacing(css, {path: 2}))
        self.assertEqual(1, len(self.spacing(css, {path: 1})))
        self.assertEqual(1, len(self.spacing(css, {path: 3})))
        self.assertEqual(1, len(self.spacing(css)))
        self.assertEqual([], self.spacing(".a { margin: 0; }\n", path="assets/styles/base.css"))
        self.assertEqual(1, len(self.spacing(".a { margin: 0; }\n", {"assets/styles/gone.css": 1})))

    def vue(self, rule, text, config=None, path="assets/vue/components/a/A.vue"):
        return [why for _, _, why in rules_local.PER_REPO[rule](".", [(path, text)], config or {})]

    def styled(self, rule, css, config=None, path="assets/vue/components/a/A.vue"):
        return self.vue(rule, "<template><div /></template>\n<style scoped>\n%s</style>\n" % css, config, path)

    def test_a_form_component_reports_its_unsaved_input(self):
        form = "assets/vue/components/a/AForm.vue"
        composable = ("assets/vue/composables/useDraft.ts", "export function useDraft() { useFormDirty(dirty, source); }\n")

        def scan(text, config=None):
            return list(rules_local.PER_REPO["form-dirty"](".", [(form, text), composable], config or {}))

        self.assertEqual(1, len(scan("<script setup>\nconst name = ref('');\n</script>\n")))
        self.assertEqual([], scan("<script setup>\nuseFormDirty(dirty, () => name.value);\n</script>\n"))
        self.assertEqual([], scan("<script setup>\nconst draft = useDraft();\n</script>\n"))
        self.assertEqual([], scan("<template />\n", {"formDirty": {form: "reason"}}))
        self.assertEqual(1, len(scan("useFormDirty(a, b)\n", {"formDirty": {form: "reason"}})))

    def test_no_browser_test_is_added_that_mocks_an_error_answer(self):
        def scan(specs, limits=None):
            with tempfile.TemporaryDirectory() as root:
                for name, text in specs.items():
                    self_path = os.path.join(root, "e2e", "tests", name)
                    os.makedirs(os.path.dirname(self_path), exist_ok=True)
                    with open(self_path, "w") as handle:
                        handle.write(text)
                return list(rules_local.PER_REPO["mocked-errors"](root, [], {"mockedErrors": limits or {}}))

        mocked = "await page.route(api, (route) => route.fulfill({ status: 422, json: {} }));\n"
        self.assertEqual(1, len(scan({"a.spec.js": mocked})))
        self.assertEqual(1, len(scan({"a.spec.js": "const failure = { status: 500 };\nroute.fulfill(failure);\n"})))
        self.assertEqual(1, len(scan({"a.spec.js": "const GONE = 404;\nroute.fulfill({ status: GONE });\n"})))
        self.assertEqual(1, len(scan({"a.spec.js": "route.fulfill(failure);\n", "support/failures.js": "export const failure = { status: 500 };\n"})))
        self.assertEqual([], scan({"a.spec.js": "route.fulfill({ status: 200, json: [] });\nexpect(response.status()).toBe(422);\n"}))
        self.assertEqual([], scan({"load-failure-pages.spec.js": mocked, "dialogs.spec.js": mocked, "page-chrome.spec.js": mocked}))
        self.assertEqual([], scan({"a.spec.js": mocked}, {"e2e/tests/a.spec.js": 1}))
        self.assertEqual(1, len(scan({"a.spec.js": mocked}, {"e2e/tests/a.spec.js": 2})))

    def test_a_single_grid_column_cannot_outgrow_the_screen(self):
        path = "assets/vue/pages/ProductDetailPage.vue"
        self.assertEqual(1, len(self.restricted_in_repo(path, ".page__grid { grid-template-columns: 1fr; }\n")))
        self.assertEqual(1, len(self.restricted_in_repo("assets/styles/base.css", ".grid { grid-template-columns: 1fr }\n")))
        for allowed in ("minmax(0, 1fr)", "auto 1fr", "1fr 1fr"):
            self.assertEqual([], self.restricted_in_repo(path, ".page__grid { grid-template-columns: %s; }\n" % allowed), allowed)

    def test_font_sizes_use_the_tokens(self):
        self.assertEqual(1, len(self.styled("font-size-scale", ".a { font-size: 1.35rem; }\n")))
        self.assertEqual(1, len(self.styled("font-size-scale", ".a { font-size: 14px; }\n", path="assets/styles/base.css")))
        for allowed in ("font-size: var(--font-size-lg);", "font-size: inherit;", "font-size: 100%;", "width: 6rem;", "padding: 0.5rem;"):
            self.assertEqual([], self.styled("font-size-scale", ".a { %s }\n" % allowed), allowed)

    def test_font_size_offenders_are_a_ratchet(self):
        css, path = ".a { font-size: 1.35rem; }\n.b { font-size: 1rem; }\n", "assets/vue/components/a/A.vue"
        self.assertEqual([], self.styled("font-size-scale", css, {"fontSizeScale": {path: 2}}))
        self.assertEqual(1, len(self.styled("font-size-scale", css, {"fontSizeScale": {path: 1}})))
        self.assertEqual(1, len(self.styled("font-size-scale", css, {"fontSizeScale": {path: 3}})))

    FIELD = "<FormField %s>\n<BaseMoneyField :placeholder=\"formatCents(price)\" />\n</FormField>\n"

    def test_a_computed_default_is_marked_in_its_field(self):
        self.assertEqual(1, len(self.vue("computed-default", self.FIELD % ':label="x"')))
        self.assertEqual([], self.vue("computed-default", self.FIELD % ':label="x" :aside="t(\'follows\', { a: b => c })"'))
        self.assertEqual(1, len(self.vue("computed-default", self.FIELD % ':aside="x"' + "<FormField :label=\"y\"><input :placeholder=\"p\"></FormField>")))
        self.assertEqual([], self.vue("computed-default", "<input :placeholder=\"t('a.example')\">"))
        self.assertEqual([], self.vue("computed-default", "<input :placeholder=\"ok ? undefined : t('a.example')\">"))
        self.assertEqual(1, len(self.vue("computed-default", "<input :placeholder=\"share ?? t('a.example')\">")))

    def test_a_computed_default_allow_needs_a_reason_and_a_hit(self):
        path = "assets/vue/components/a/A.vue"
        self.assertEqual([], self.vue("computed-default", self.FIELD % "", {"computedDefault": {path: "forwards the prop"}}))
        self.assertEqual(1, len(self.vue("computed-default", "<input>", {"computedDefault": {path: "forwards the prop"}})))

    def test_an_accent_border_means_a_state(self):
        for decorative in (".a { border-left: 0.25rem solid var(--color-accent); }", ".a { border: 0.0625rem solid var(--color-accent-soft); }", ".b { border-color: var(--color-accent); }", ".a, .a:hover { border: 1px solid var(--color-accent); }", ".a--abandoned { border-color: var(--color-accent); }", ".a--unchecked { border-color: var(--color-accent); }", ".a__already { border-color: var(--color-accent); }"):
            self.assertEqual(1, len(self.styled("accent-border", decorative + "\n")), decorative)
        for state in (".a--selected { border-color: var(--color-accent); }", ".a[data-state='on'] { border-top-color: var(--color-accent); }", ".a:hover { border-color: var(--color-accent); }", ".a:focus-visible { border-color: var(--color-accent); }", ".a__done { border: 1px solid var(--color-accent); }", ".a--on, .a:hover { border-color: var(--color-accent); }", ":is(input, textarea):focus { border-color: var(--color-accent); }", ".a { border-color: var(--color-subtle); background: var(--color-accent); }"):
            self.assertEqual([], self.styled("accent-border", state + "\n"), state)
        self.assertEqual(1, len(self.styled("accent-border", "@media (width < 40rem) {\n.a { border-color: var(--color-accent); }\n}\n")))

    def test_an_accent_border_allow_needs_a_hit(self):
        path = "assets/vue/components/a/A.vue"
        self.assertEqual([], self.styled("accent-border", ".a--next { border-color: var(--color-accent); }\n", {"accentBorder": {path: "the next lot"}}))
        self.assertEqual(1, len(self.styled("accent-border", ".a { color: red; }\n", {"accentBorder": {path: "the next lot"}})))

    def test_tables_go_through_data_table(self):
        self.assertEqual(1, len(self.vue("data-table", "<template><table /></template>")))
        self.assertEqual([], self.vue("data-table", "<template><table /></template>", path="assets/vue/components/ui/DataTable.vue"))
        self.assertEqual([], self.vue("data-table", "<template><DataTable /></template>"))
        path = "assets/vue/components/a/A.vue"
        self.assertEqual([], self.vue("data-table", "<template><table /></template>", {"dataTable": {path: "editable lines"}}))
        self.assertEqual(1, len(self.vue("data-table", "<template><div /></template>", {"dataTable": {path: "editable lines"}})))

    def merge_keys(self, body):
        files = [("src/Order/Domain/Order.php", "class Order {\n    private function mergeObstacleWith(self $other): ?string\n    {\n%s    }\n}\n" % body)]
        config = {"mergeKeys": {"src/Order/Domain/Order.php": ["eventId", "source", "channelId"]}}
        return list(rules_local.PER_REPO["merge-keys"](".", files, config))

    def test_a_merge_rule_must_mention_every_grouping_property(self):
        body = "        return $this->eventId === $other->eventId && $this->source === $other->source;\n"
        self.assertEqual(1, len(self.merge_keys(body)))
        self.assertEqual([], self.merge_keys(body + "        $this->channelId;\n"))

    def repo(self, rule, files, config):
        return [why for _, _, why in rules_local.PER_REPO[rule](".", files, config)]

    def test_single_writer_lets_only_listed_methods_change_a_property(self):
        path = "src/Order/Domain/Order.php"
        entry = {"file": path, "props": ["lines"], "writers": ["addLine"], "reason": "guarded"}
        text = "class Order {\n function addLine() { $this->lines[] = $l; }\n function sneaky() { $this->lines->add($l); }\n function read() { return $this->lines == []; }\n}\n"
        problems = self.repo("single-writer", [(path, text)], {"singleWriter": [entry]})
        self.assertEqual(1, len(problems))
        self.assertIn("sneaky() changes lines", problems[0])
        self.assertIn("guarded", problems[0])
        for write in ("$this->lines = [];", "$this->lines->removeElement($l);", "$this->lines->clear();"):
            self.assertEqual(1, len(self.repo("single-writer", [(path, "function other() { %s }" % write)], {"singleWriter": [{**entry, "writers": []}]})))
        self.assertEqual([], self.repo("single-writer", [(path, "function addLine() { $this->lines[] = $l; }\nfunction read() { return $this->lines; }")], {"singleWriter": [entry]}))

    def test_single_writer_watches_every_property_of_an_entry(self):
        path = "src/Design/Domain/Design.php"
        entry = {"file": path, "props": ["status", "validatedAt", "current"], "writers": ["markValidated"], "reason": "together"}
        self.assertEqual(1, len(self.repo("single-writer", [(path, "function markValidated() {}\nfunction workOn() { $this->current = true; }")], {"singleWriter": [entry]})))
        self.assertEqual([], self.repo("single-writer", [(path, "function markValidated() { $this->validatedAt = $at; $this->current = false; }")], {"singleWriter": [entry]}))

    def test_single_writer_can_require_a_guard_call(self):
        path = "src/Order/Domain/Order.php"
        entry = {"file": path, "props": ["lines"], "writers": ["addLine"], "mustCall": "assertOpen", "reason": "guarded"}
        self.assertEqual(1, len(self.repo("single-writer", [(path, "function addLine() { $this->lines[] = $l; }")], {"singleWriter": [entry]})))
        self.assertEqual([], self.repo("single-writer", [(path, "function addLine() { $this->assertOpen(); $this->lines[] = $l; }")], {"singleWriter": [entry]}))

    def test_single_writer_guard_covers_variant_writers_of_a_rendition(self):
        path = "src/Design/Domain/Rendition.php"
        entry = {"file": path, "props": ["variants"], "writers": ["adjust", "renameVariant"], "mustCall": "variantSet", "reason": "checked labels"}
        unchecked = "function adjust($v) { $this->variants = $v; }\nfunction renameVariant() { $this->variants = $this->variantSet()->renamed($a, $b)->labels(); }"
        checked = "function adjust($v) { $this->variants = $this->variantSet()->replacedBy($v)->labels(); }\nfunction renameVariant() { $this->variants = $this->variantSet()->renamed($a, $b)->labels(); }"
        self.assertEqual(1, len(self.repo("single-writer", [(path, unchecked)], {"singleWriter": [entry]})))
        self.assertEqual([], self.repo("single-writer", [(path, checked)], {"singleWriter": [entry]}))

    def test_a_line_quantity_changes_only_with_its_takings(self):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        constructor = "    public function __construct()\n    {\n        $this->takings = Takings::at(new Ulid(), $quantity);\n        $this->quantity = $this->takings->quantity();\n    }\n"
        add = "    public function add(Takings $taken): void\n    {\n        $this->takings = $this->takings->plus($taken);\n        $this->quantity = $this->takings->quantity();\n    }\n"
        identify = "    public function identify(): void\n    {\n        $this->takings = Takings::at(new Ulid(), $this->takings->quantity());\n    }\n"
        counted = "    public function countedFrom(): void\n    {\n        $this->takings = $this->takings->countedFrom($uncounted, $moment);\n        $this->quantity = $this->takings->quantity();\n    }\n"
        bumped = "    public function add(int $quantity): void\n    {\n        $this->quantity += $quantity;\n    }\n"
        guarded = "    public function add(Takings $taken): void\n    {\n        if ($taken->quantity() < 1) {\n            throw new InvalidOrderQuantity();\n        }\n        $this->quantity += $taken->quantity();\n    }\n"
        sneaky = "    public function reprice(): void\n    {\n        $this->takings = $this->takings->plus($taken);\n    }\n"

        def problems(text):
            files = [("src/Order/Domain/OrderLine.php", text), ("src/Order/Domain/OrderSupply.php", constructor + add)]
            return [why for why in self.repo("single-writer", files, config) if "OrderLine" in why or "takings" in why]

        self.assertEqual([], problems(constructor + add + identify + counted))
        self.assertTrue(any("add() must call takings->quantity()" in why for why in problems(constructor + bumped + identify + counted)))
        self.assertTrue(any("add() must call takings->quantity()" in why for why in problems(constructor + guarded + identify + counted)))
        self.assertTrue(any("reprice() changes takings, quantity" in why for why in problems(constructor + add + identify + counted + sneaky)))

    def test_the_listed_order_mutations_check_that_the_order_is_open(self):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        path = "src/Order/Domain/Order.php"
        entry = config["mustCall"][0]
        config = {"mustCall": [entry]}
        guarded = "class Order {\n" + "".join("    public function %s(): void\n    {\n        $this->requireOpen();\n    }\n" % name for name in entry["methods"]) + "}\n"
        unguarded = guarded.replace("function recost(): void\n    {\n        $this->requireOpen();", "function recost(): void\n    {")

        self.assertEqual([], self.repo("must-call", [(path, guarded)], config))
        problems = self.repo("must-call", [(path, unguarded)], config)
        self.assertEqual(1, len(problems))
        self.assertIn("recost() must call requireOpen()", problems[0])
        self.assertEqual(1, len(self.repo("must-call", [(path, guarded.replace("function takeIn", "function takenIn"))], config)))
        self.assertEqual(1, len(self.repo("must-call", [], config)))

    def test_single_writer_entries_follow_the_code(self):
        entry = {"file": "src/Order/Domain/Order.php", "props": ["lines"], "writers": ["addLine"], "reason": "guarded"}
        self.assertEqual(1, len(self.repo("single-writer", [], {"singleWriter": [entry]})))
        self.assertEqual(1, len(self.repo("single-writer", [(entry["file"], "function other() {}")], {"singleWriter": [entry]})))

    def test_only_callers_may_call_a_method(self):
        config = {"onlyCallers": [{"method": "chargesOn", "allowed": ["src/Order/Application/Recompute/*"], "reason": "recompute only"}]}
        call = "$order->chargesOn($event);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Application/Recompute/RecomputeHandler.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/Order.php", "public function chargesOn($event) {}\n")], config))

    def test_an_event_is_rescheduled_only_through_the_scheduler(self):
        config = {"onlyCallers": [self.configured("onlyCallers", method="reschedule")]}
        call = "$event->reschedule($period);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Planning/Application/Release/ReleaseHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Event/Domain/EventScheduler.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("tests/Unit/Event/Domain/EventTest.php", call)], config))

    def test_only_the_listener_catches_a_unique_violation(self):
        catch = "try {\n} catch (UniqueConstraintViolationException $violation) {\n}\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", catch)))
        self.assertEqual([], self.restricted_in_repo("src/Shared/Presentation/Api/UniqueConstraintViolationListener.php", catch))
        self.assertEqual([], self.restricted_in_repo("src/Order/Application/PlaceOrder/PlaceOrderHandler.php", "use Doctrine\\DBAL\\Exception\\UniqueConstraintViolationException;\n"))

    def unique_conflicts(self, text, keys, config=None, path="src/Supply/Domain/Supplier.php"):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for language, present in keys.items():
                body = "conflict:\n" + "".join("    %s: 'm'\n" % key for key in present) + "design:\n    empty: 'm'\n"
                (root / "translations").mkdir(exist_ok=True)
                (root / "translations" / ("exceptions+intl-icu.%s.yaml" % language)).write_text(body, encoding="utf-8")
            return [why for _, _, why in rules_local.PER_REPO["unique-conflict-messages"](str(root), [(path, text)], config or {})]

    def test_a_unique_constraint_needs_its_conflict_message_in_both_languages(self):
        text = "#[ORM\\UniqueConstraint(name: 'supplier_workspace_name', columns: ['workspace_id', 'name'])]\nclass Supplier {}\n"
        self.assertEqual([], self.unique_conflicts(text, {"fr": ["supplier_workspace_name"], "en": ["supplier_workspace_name"]}))
        missing = self.unique_conflicts(text, {"fr": ["supplier_workspace_name"], "en": ["generic"]})
        self.assertEqual(1, len(missing))
        self.assertIn("exceptions+intl-icu.en.yaml", missing[0])
        self.assertEqual(2, len(self.unique_conflicts(text, {})))

    def test_a_unique_index_needs_its_conflict_message(self):
        text = "#[ORM\\Index(name: 'line_uniq', columns: ['a'], options: ['unique' => true])]\nclass Line {}\n"
        self.assertEqual(2, len(self.unique_conflicts(text, {"fr": [], "en": []})))
        self.assertEqual([], self.unique_conflicts("#[ORM\\Index(name: 'line_idx', columns: ['a'])]\nclass Line {}\n", {"fr": [], "en": []}))

    def test_a_unique_constraint_is_found_whatever_its_layout_and_must_be_named(self):
        keys = {"fr": [], "en": []}
        unnamed = "#[ORM\\UniqueConstraint(columns: ['workspace_id', 'name'])]\nclass Supplier {}\n"
        self.assertEqual(1, len(self.unique_conflicts(unnamed, keys)))
        self.assertIn("name", self.unique_conflicts(unnamed, keys)[0])
        self.assertEqual(2, len(self.unique_conflicts("#[ORM\\UniqueConstraint(columns: ['x'], name: 'a_b')]\nclass A {}\n", keys)))
        self.assertEqual(2, len(self.unique_conflicts("#[ORM\\UniqueConstraint(\n    name: 'a_b',\n    columns: ['x'],\n)]\nclass A {}\n", keys)))
        self.assertEqual(2, len(self.unique_conflicts("#[ORM\\Index(name: 'a_c', columns: ['x'],\n    options: ['unique' => true])]\nclass A {}\n", keys)))
        self.assertEqual([], self.unique_conflicts("#[ORM\\UniqueConstraint(columns: ['x'], name: 'a_b')]\nclass A {}\n", {"fr": ["a_b"], "en": ["a_b"]}))

    def test_a_unique_column_outside_the_id_is_listed_with_a_reason(self):
        column = "    #[ORM\\Column(length: 180, unique: true)]\n    private string $email;\n"
        identifier = "    #[ORM\\Id]\n    #[ORM\\Column(type: UlidType::NAME, unique: true)]\n    private Ulid $id;\n"
        self.assertEqual(1, len(self.unique_conflicts(column, {})))
        self.assertEqual([], self.unique_conflicts(column, {}, {"uniqueColumns": {"src/Supply/Domain/Supplier.php": "claimed once"}}))
        self.assertEqual([], self.unique_conflicts(identifier, {}))

    def test_every_unique_column_exception_carries_a_reason(self):
        config = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))
        self.assertTrue(all(os.path.isfile(Path(__file__).parents[1] / path) and reason for path, reason in config["uniqueColumns"].items()))

    def configured(self, key, **match):
        entries = json.loads((Path(__file__).parents[1] / "rules.json").read_text())[key]
        return next(entry for entry in entries if all(entry.get(name) == value for name, value in match.items()))

    def test_a_product_changes_its_variants_only_through_product_variants(self):
        entry = self.configured("singleWriter", file="src/Product/Domain/Product.php")
        config = {"singleWriter": [entry]}
        path = entry["file"]
        guarded = "function addVariant() { $this->variants = $this->variantSet()->with($v)->labels(); }\n"
        sneaky = "function classify() { $this->variants[] = $v; }\n"
        forgetful = "function removeVariant() { $this->variants = array_values($this->variants); }\n"
        others = "".join("function %s() { $this->variants = $this->variantSet()->labels(); }\n" % name for name in entry["writers"] if name != "addVariant")
        self.assertEqual([], self.repo("single-writer", [(path, guarded + others)], config))
        self.assertEqual(1, len(self.repo("single-writer", [(path, guarded + others + sneaky)], config)))
        self.assertEqual(1, len(self.repo("single-writer", [(path, guarded + others.replace("function removeVariant() { $this->variants = $this->variantSet()->labels(); }", forgetful.strip()))], config)))

    def test_the_units_on_hand_change_only_in_the_stock_item_moves(self):
        entry = self.configured("singleWriter", file="src/Stock/Domain/StockItem.php")
        config = {"singleWriter": [entry]}
        path = entry["file"]
        moves = "".join("function %s() { $this->onHand += 1; }\n" % name for name in entry["writers"])
        sneaky = "function isLowAt() { $this->onHand = 0; }\n"
        self.assertEqual([], self.repo("single-writer", [(path, moves + "function onHand() { return $this->onHand; }\n")], config))
        self.assertEqual(1, len(self.repo("single-writer", [(path, moves + sneaky)], config)))
        self.assertEqual([], [name for name in entry["writers"] if name not in ("receive", "withdraw", "restate") and name not in entry["writerReasons"]])

    def test_only_stock_lots_change_the_lots(self):
        for method in ("consume", "refill", "restated"):
            config = {"onlyCallers": [self.configured("onlyCallers", method=method)]}
            call = "$lot->%s(1);\n" % method
            self.assertEqual(1, len(self.repo("only-callers", [("src/Stock/Domain/StockItem.php", call)], config)))
            self.assertEqual(1, len(self.repo("only-callers", [("src/Stock/Application/SaleStock.php", call)], config)))
            self.assertEqual([], self.repo("only-callers", [("src/Stock/Domain/StockLots.php", call)], config))
            self.assertEqual([], self.repo("only-callers", [("tests/Unit/Stock/Domain/StockLotsTest.php", call)], config))

    def test_a_rendition_records_its_product_only_through_the_design(self):
        entry = self.configured("onlyCallers", method="linkProduct")
        config = {"onlyCallers": [entry]}
        call = "$rendition->linkProduct($productId);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Design/Application/DesignProduction.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Design/Domain/Design.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("tests/Unit/Design/Domain/DesignTest.php", call)], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry["allowReasons"]])

    def test_a_handler_applies_an_atomic_change_only_where_it_must_hold_the_workspace_lock(self):
        entry = self.configured("onlyCallers", method="apply")
        config = {"onlyCallers": [entry]}
        injection = "    public function __construct(\n        private AtomicChange $atomicChange,\n    ) {}\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Reference/Application/ChangeReferenceFormat/ChangeReferenceFormatHandler.php", injection)], config)))
        self.assertEqual(1, len(self.repo("only-callers", [("src/Order/Infrastructure/Console/OtherCommand.php", "private AtomicChange $atomic,\n")], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Integration/Application/ImportSales/ImportSalesHandler.php", injection)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Infrastructure/Console/CoverRuleDiscountsCommand.php", "private AtomicChange $atomic,\n")], config))
        self.assertEqual([], self.repo("only-callers", [("src/Shared/Infrastructure/Persistence/Doctrine/DoctrineAtomicChange.php", "final class DoctrineAtomicChange implements AtomicChange\n")], config))
        self.assertEqual([], self.repo("only-callers", [("tests/Functional/Shared/Infrastructure/Persistence/WorkspaceLockTest.php", "$atomic->apply(fn () => 1);\n")], config))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/Order.php", "$order->discounts()->apply($basket->discounts);\n"), ("src/Shared/Presentation/LocaleListener.php", "$this->apply($request, $locale);\n")], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry["allowReasons"]])

    def test_a_type_changes_its_variants_only_through_type_variants(self):
        entry = self.configured("singleWriter", file="src/Product/Domain/Category.php")
        config = {"singleWriter": [entry]}
        path = entry["file"]
        guarded = "".join("function %s() { $this->variants = $this->variantSet()->labels(); $this->archivedVariants = $this->variantSet()->archivedLabels(); }\n" % name for name in entry["writers"])
        sneaky = "function classify() { $this->archivedVariants[] = $v; }\n"
        forgetful = "function defineVariants() { $this->variants = array_values($v); }\n"
        self.assertEqual([], self.repo("single-writer", [(path, guarded)], config))
        self.assertEqual(1, len(self.repo("single-writer", [(path, guarded + sneaky)], config)))
        unguarded = guarded.replace("function defineVariants() { $this->variants = $this->variantSet()->labels(); $this->archivedVariants = $this->variantSet()->archivedLabels(); }", forgetful.strip())
        self.assertEqual(1, len(self.repo("single-writer", [(path, unguarded)], config)))

    def test_only_product_use_cases_offer_variants_to_a_type(self):
        for method in ("offerVariant", "offerVariants"):
            entry = self.configured("onlyCallers", method=method)
            config = {"onlyCallers": [entry]}
            call = "$type->%s($variants);\n" % method
            self.assertEqual(1, len(self.repo("only-callers", [("src/Product/Domain/Product.php", call)], config)))
            self.assertEqual(1, len(self.repo("only-callers", [("src/Integration/Application/ImportSales/ExternalItemCreator.php", call)], config)))
            self.assertEqual([], self.repo("only-callers", [("src/Product/Application/NewProducts.php", call)], config))
            self.assertEqual([], self.repo("only-callers", [("tests/Unit/Product/Domain/ProductTest.php", call)], config))
            outside = [glob for glob in entry["allowed"] if not glob.startswith(("src/Product/Application/", "tests/"))]
            self.assertEqual([], [glob for glob in outside if glob not in entry["allowReasons"]])

    def test_an_email_changes_only_through_sign_in(self):
        entry = self.configured("onlyCallers", method="changeEmail")
        config = {"onlyCallers": [entry]}
        call = "$user->changeEmail($email);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Identity/Application/ChooseLanguage/ChooseLanguageHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Identity/Application/SignIn/SignInHandler.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("tests/Unit/Identity/Domain/UserTest.php", call)], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry.get("allowReasons", {})])

    def test_a_service_token_is_refreshed_remotely_only_by_token_rotation(self):
        entry = self.configured("onlyCallers", method="refresh")
        config = {"onlyCallers": [entry]}
        call = "$tokens = $connector->refresh($credentials);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Integration/Application/ServiceCredentials.php", call)], config)))
        self.assertEqual(1, len(self.repo("only-callers", [("src/Integration/Application/ImportSales/ImportSalesHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Integration/Application/TokenRotation.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("tests/Functional/Integration/Application/ImportEtsySalesTest.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Integration/Application/AuthorizingConnector.php", "public function refresh(Credentials $credentials): Tokens;\n")], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry["allowReasons"]])

    def test_the_channels_current_rates_are_read_only_by_a_merge_and_a_recalculation(self):
        entry = self.configured("onlyCallers", method="chargesOn")
        config = {"onlyCallers": [entry]}
        call = "$charges->chargesOn($this);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Order/Application/GrantOrderDiscount/GrantOrderDiscountHandler.php", call)], config)))
        self.assertEqual(1, len(self.repo("only-callers", [("src/Integration/Application/ImportSales/ImportedOrderPlacement.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/Order.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/OrderMerge.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/ChannelChargePolicy.php", "public function chargesOn(Order $order): array;\n")], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry["allowReasons"]])

    def test_an_order_takes_another_in_only_through_order_merge(self):
        entry = self.configured("onlyCallers", method="takeIn")
        config = {"onlyCallers": [entry]}
        call = "$into->takeIn($other, $rates);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Order/Application/MergeOrders/MergeOrdersHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Order/Domain/OrderMerge.php", call)], config))
        self.assertEqual([], [glob for glob in entry["allowed"] if not glob.startswith("tests/") and glob not in entry["allowReasons"]])

    def test_an_order_method_takes_the_channel_policy_only_to_recompute(self):
        path = "src/Order/Domain/Order.php"
        sneaky = "public function grantDiscount(callable $grantOn, ChannelChargePolicy $charges): void\n{\n}\n"
        multiline = "public static function place(\n    string $reference,\n    ChannelChargePolicy $charges,\n): self\n{\n}\n"
        self.assertEqual(1, len(self.restricted_in_repo(path, sneaky)))
        self.assertEqual(1, len(self.restricted_in_repo(path, multiline)))
        self.assertEqual(1, len(self.restricted_in_repo(path, "public function absorb(self $other, ChannelChargePolicy $charges): void\n{\n}\n")))
        self.assertEqual([], self.restricted_in_repo(path, "public function recomputeCharges(ChannelChargePolicy $charges): void\n{\n}\n"))
        self.assertEqual([], self.restricted_in_repo(path, "use App\\Order\\Domain\\ChannelChargePolicy;\n"))

    def test_the_billing_of_an_order_changes_only_in_the_methods_that_import_settle_stamp_merge_or_recompute_it(self):
        entry = self.configured("singleWriter", file="src/Order/Domain/Order.php")
        config = {"singleWriter": [entry]}
        path = entry["file"]
        writers = "".join("function %s() { $this->billing = $billing; }\n" % name for name in entry["writers"])
        self.assertEqual(["__construct", "imported", "settleSaleFee", "stamp", "takeIn", "recomputeCharges"], entry["writers"])
        self.assertEqual([], self.repo("single-writer", [(path, writers + "function channelCharges() { return $this->billing; }\n")], config))
        self.assertEqual(1, len(self.repo("single-writer", [(path, writers + "function grantDiscount() { $this->billing = []; }\n")], config)))
        self.assertEqual([], [name for name in entry["writers"] if name not in ("takeIn", "recomputeCharges") and name not in entry["writerReasons"]])

    def order_writer(self, prop):
        entries = json.loads((Path(__file__).parents[1] / "rules.json").read_text())["singleWriter"]
        entry = next(entry for entry in entries if entry["file"].startswith("src/Order/Domain/Order") and prop in entry["props"])
        return entry, {"singleWriter": [entry]}

    def test_an_order_changes_its_lines_supplies_and_imported_sales_only_through_their_wrappers(self):
        entry, config = self.order_writer("importedSales")
        path = entry["file"]
        wrapped = "function takeIn() { $this->lineSet()->absorb($l); }\nfunction __construct() { $this->lines = new ArrayCollection(); $this->supplies = new ArrayCollection(); $this->importedSales = new ArrayCollection(); }\n"
        self.assertEqual(["lines", "supplies", "importedSales"], entry["props"])
        self.assertEqual([], self.repo("single-writer", [(path, wrapped)], config))
        for write in ("$this->lines->add($line);", "$this->supplies->removeElement($supply);", "$this->importedSales->clear();", "$this->importedSales = [];"):
            self.assertEqual(1, len(self.repo("single-writer", [(path, wrapped + "function sneaky() { %s }\n" % write)], config)), write)

    def test_an_order_status_changes_only_in_refund_and_cancel(self):
        entry, config = self.order_writer("status")
        path = entry["file"]
        writers = "".join("function %s() { $this->status = $s; $this->refundedAt = $at; }\n" % name for name in entry["writers"])
        self.assertEqual(["refund", "cancel"], entry["writers"])
        self.assertEqual([], self.repo("single-writer", [(path, writers + "function isRefunded() { return $this->status !== $s; }\n")], config))
        self.assertEqual(1, len(self.repo("single-writer", [(path, writers + "function settle() { $this->status = $s; }\n")], config)))
        self.assertEqual(1, len(self.repo("single-writer", [(path, writers + "function settle() { $this->refundedAt = $at; }\n")], config)))

    def test_an_order_records_its_figures_only_in_record(self):
        entry, config = self.order_writer("figures")
        path = entry["file"]
        writers = "function recordFigures() { %s }\n" % " ".join("$this->%s = $f;" % prop for prop in entry["props"])
        self.assertEqual(["figures"], entry["props"])
        self.assertEqual(["recordFigures"], entry["writers"])
        self.assertEqual([], self.repo("single-writer", [(path, writers + "function figures() { return $this->figures; }\n")], config))
        for prop in entry["props"]:
            self.assertEqual(1, len(self.repo("single-writer", [(path, writers + "function stamp() { $this->%s = $f; }\n" % prop)], config)), prop)

    def test_an_order_never_records_its_sales_and_its_channel_costs_apart(self):
        path = "src/Order/Domain/Order.php"
        self.assertEqual(1, len(self.restricted_in_repo(path, "$this->recordSales();\n")))
        self.assertEqual(1, len(self.restricted_in_repo(path, "$this->recordChannelCosts();\n")))
        self.assertEqual([], self.restricted_in_repo(path, "$this->record();\n"))

    def test_an_order_source_is_labelled_through_connectors_label_of(self):
        entry = self.configured("restricted", pattern=r"connectors->get\(\$\w+->source\(\)\)")
        call = "$service = $this->connectors->get($order->source())->describe()->label;\n"
        self.assertEqual(1, len(self.restricted_in_repo("src/Order/Application/OrderCharges.php", call)))
        self.assertEqual([], self.restricted_in_repo("src/Order/Application/OrderCharges.php", "$label = $this->connectors->labelOf($order->source());\n"))
        self.assertEqual([], self.restricted_in_repo("src/Integration/Application/ServiceTokens.php", "$this->connectors->get($connection->service());\n"))
        self.assertEqual([], self.restricted_in_repo("src/Product/Application/MoveVariant/MovedSales.php", call))
        self.assertEqual(set(entry["allow"]), set(entry["allowReasons"]))

    def test_restricted_patterns_are_refused_in_their_paths(self):
        entry = {"paths": ["src/*"], "pattern": r"\bexit\(", "allow": ["src/Kernel.php"], "reason": "no exit"}
        config = {"restricted": [entry]}
        self.assertEqual(1, len(self.repo("restricted", [("src/Order/Domain/Order.php", "exit(1);\n")], config)))
        self.assertEqual([], self.repo("restricted", [("src/Kernel.php", "exit(1);\n")], config))
        self.assertEqual([], self.repo("restricted", [("assets/a.js", "exit(1);\n")], config))
        unless = {"restricted": [{**entry, "unless": r"\bcleanup\("}]}
        self.assertEqual([], self.repo("restricted", [("src/Order/Domain/Order.php", "exit(1);\ncleanup();\n")], unless))

    def test_intdiv_is_refused_outside_the_allowed_files(self):
        entry = next(entry for entry in json.loads((Path(__file__).parents[1] / "rules.json").read_text())["restricted"] if "intdiv" in entry["pattern"])
        config = {"restricted": [entry]}
        code = "return intdiv($a, $b);\n"
        self.assertEqual(1, len(self.repo("restricted", [("src/Order/Domain/DiscountShares.php", code)], config)))
        self.assertEqual([], self.repo("restricted", [("src/Shared/Domain/CostAllocation.php", code)], config))

    def test_secrets_are_not_sealed_with_secretbox_or_with_empty_associated_data(self):
        entries = json.loads((Path(__file__).parents[1] / "rules.json").read_text())["restricted"]
        config = {"restricted": [*(entry for entry in entries if "secretbox" in entry["pattern"]), next(entry for entry in entries if "aead" in entry["pattern"])]}
        path = "src/Identity/Infrastructure/Crypto/SodiumSecretCipher.php"
        self.assertEqual(1, len(self.repo("restricted", [(path, "$a = sodium_crypto_secretbox($text, $nonce, $key);\n")], config)))
        self.assertEqual(1, len(self.repo("restricted", [(path, "$a = sodium_crypto_secretbox_open($text, $nonce, $key);\n")], config)))
        self.assertEqual([], self.repo("restricted", [(path, "$k = sodium_crypto_secretbox_keygen();\n")], config))
        self.assertEqual(1, len(self.repo("restricted", [(path, "sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($text, '', $nonce, $key);\n")], config)))
        self.assertEqual([], self.repo("restricted", [(path, "sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($text, $binding, $nonce, $key);\n")], config))

    def test_a_busy_flag_is_not_set_by_hand_in_pages_and_components(self):
        entry = next(entry for entry in json.loads((Path(__file__).parents[1] / "rules.json").read_text())["restricted"] if "saving" in entry["pattern"])
        config = {"restricted": [entry]}
        code = "saving.value = true;\n"
        self.assertEqual(1, len(self.repo("restricted", [("assets/vue/pages/StockCheckPage.vue", code)], config)))
        self.assertEqual(1, len(self.repo("restricted", [("assets/vue/components/stock/Form.vue", "busy.value = false;\n")], config)))
        self.assertEqual([], self.repo("restricted", [("assets/vue/pages/OrderCheckPage.vue", code)], config))
        self.assertEqual([], self.repo("restricted", [("assets/vue/composables/useFormSubmit.ts", code)], config))
        self.assertEqual([], self.repo("restricted", [("assets/vue/pages/StockCheckPage.vue", "const { run, busy } = useMutation();\n")], config))

    def test_a_sort_comparing_one_key_must_break_ties(self):
        entry = {"paths": ["src/*/Domain/*"], "pattern": r"\bu[a]?sort\([^\n<?|]* <=> (?!\[)[^\n<?|]*\n", "allow": ["src/Purchasing/Domain/SupplierOrder.php"], "reason": "break ties on the id"}
        config = {"restricted": [entry]}
        single = "usort($a, static fn (X $a, X $b): int => $a->since() <=> $b->since());\n"
        broken = "usort($a, static fn (X $a, X $b): int => [$a->since(), (string) $a->id()] <=> [$b->since(), (string) $b->id()]);\n"
        self.assertEqual(1, len(self.repo("restricted", [("src/Product/Domain/ProductPrices.php", single)], config)))
        self.assertEqual(1, len(self.repo("restricted", [("src/Product/Domain/A.php", "uasort($a, static fn ($a, $b): int => $b['n'] <=> $a['n']);\n")], config)))
        self.assertEqual([], self.repo("restricted", [("src/Product/Domain/ProductPrices.php", broken)], config))
        self.assertEqual([], self.repo("restricted", [("src/Stock/Domain/S.php", "usort($l, static fn ($a, $b): int => $a->before($b) ? -1 : 1);\n")], config))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", single)], config))

    def test_a_domain_value_is_never_cut_silently(self):
        entry = {"paths": ["src/*/Domain/*"], "pattern": r"\b(mb_)?substr\(", "allow": ["src/Integration/Domain/Authorization.php"], "reason": "refuse or keep whole"}
        config = {"restricted": [entry]}
        cut = "$this->label = mb_substr($label, 0, 255);\n"
        self.assertEqual(1, len(self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", cut)], config)))
        self.assertEqual(1, len(self.repo("restricted", [("src/Product/Domain/Abbreviation.php", "return substr($a, 0, 3);\n")], config)))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", "mb_strlen($joined) > 100;\n")], config))
        self.assertEqual([], self.repo("restricted", [("src/Integration/Domain/Authorization.php", cut)], config))
        self.assertEqual([], self.repo("restricted", [("src/Integration/Application/Cut.php", cut)], config))

    def test_a_reference_or_a_cost_label_crosses_the_domain_as_a_value_object(self):
        rules = json.loads((Path(__file__).parents[1] / "rules.json").read_text(encoding="utf-8"))["restricted"]
        entry = next(entry for entry in rules if "reference|label" in entry["pattern"])
        config = {"restricted": [entry]}
        raw = "    public function changeReference(string $reference): void\n    {\n    }\n"
        label = "    public function reviseCost(Ulid $costId, string $label, int $amount): void\n    {\n    }\n"
        wrapped = "    public function changeReference(Reference $reference): void\n    {\n    }\n"
        self.assertEqual(1, len(self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", raw)], config)))
        self.assertEqual(1, len(self.repo("restricted", [("src/Billing/Domain/Invoice.php", label)], config)))
        self.assertEqual(1, len(self.repo("restricted", [("src/Billing/Domain/Invoice.php", "    public function tag(?string $label): void\n")], config)))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", wrapped)], config))
        self.assertEqual([], self.repo("restricted", [("src/Billing/Domain/Invoice.php", "    public function __construct(string $reference, string $label)\n")], config))
        self.assertEqual([], self.repo("restricted", [("src/Billing/Domain/Invoice.php", "    public static function open(string $reference): self\n")], config))
        self.assertEqual([], self.repo("restricted", [("src/Billing/Application/Invoicing.php", raw)], config))
        self.assertEqual([], self.repo("restricted", [("src/Sales/Domain/ChannelCost.php", label)], config))
        self.assertTrue(all((Path(__file__).parents[1] / path).is_file() and path in entry["allowReasons"] for path in entry["allow"]))

    def test_a_public_domain_method_never_returns_silently_first(self):
        entry = next(entry for entry in json.loads((Path(__file__).parents[1] / "rules.json").read_text())["restricted"] if "return;" in entry["pattern"])
        config = {"restricted": [entry]}
        silent = "    public function redate(\\DateTimeImmutable $at): void\n    {\n        if (!$this->isReceived()) {\n            return;\n        }\n        $this->at = $at;\n    }\n"
        throwing = silent.replace("return;", "throw new NotReceived();")
        guarded = "    private function redate(): void\n    {\n        if (!$this->isReceived()) {\n            return;\n        }\n    }\n"
        self.assertEqual(1, len(self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", silent)], config)))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", throwing)], config))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Domain/SupplierOrder.php", guarded)], config))
        self.assertEqual([], self.repo("restricted", [("src/Planning/Domain/Restock.php", silent)], config))
        self.assertEqual([], self.repo("restricted", [("src/Purchasing/Application/SupplierOrderStock.php", silent)], config))

    def test_a_supplier_order_is_repriced_only_through_its_stock(self):
        entry = next(entry for entry in json.loads((Path(__file__).parents[1] / "rules.json").read_text())["onlyCallers"] if "priceIn" == entry["method"])
        config = {"onlyCallers": [entry]}
        call = "$order->priceIn($rate);\n"
        self.assertEqual(1, len(self.repo("only-callers", [("src/Purchasing/Application/ReviseSupplierOrder/ReviseSupplierOrderHandler.php", call)], config)))
        self.assertEqual([], self.repo("only-callers", [("src/Purchasing/Application/SupplierOrderStock.php", call)], config))
        self.assertEqual([], self.repo("only-callers", [("src/Purchasing/Domain/SupplierOrder.php", "public function priceIn($rate) {}\n")], config))

    def test_restricted_patterns_can_work_per_method(self):
        entry = {"paths": ["src/*"], "pattern": r"->findOneBy\(", "unless": r"->persist\(", "perMethod": True, "reason": "look up then persist"}
        config = {"restricted": [entry]}
        text = "function a() { $r->findOneBy([]); }\nfunction b() { $r->findOneBy([]); $m->persist($x); }\n"
        problems = [(number, why) for _, number, why in rules_local.PER_REPO["restricted"](".", [("src/A.php", text)], config)]
        self.assertEqual([1], [number for number, _ in problems])
        self.assertEqual([], self.repo("restricted", [("src/A.php", "function a() {\n if ($x) { $r->findOneBy([]); }\n $m->persist($x);\n}\n")], config))

class RefusalRulesTest(unittest.TestCase):
    REFUSALS = [
        ("src/Order/Domain/Exception/InvalidOrder.php", "<?php\nabstract class InvalidOrder extends DomainException\n{\n}\n"),
        ("src/Order/Domain/Exception/EmptyOrder.php", "<?php\nfinal class EmptyOrder extends InvalidOrder\n{\n}\n"),
    ]

    def proven(self, unit, allowed=None, functional=""):
        with tempfile.TemporaryDirectory() as directory:
            target = Path(directory, "tests/Functional/OrderTest.php")
            target.parent.mkdir(parents=True)
            target.write_text(functional, encoding="utf-8")
            files = self.REFUSALS + [("tests/Unit/OrderTest.php", unit)]
            return list(rules_local.rule_refusal_proven(directory, files, {"unprovenRefusals": allowed or {}}))

    def test_a_refusal_named_by_a_unit_test_is_proven(self):
        for unit in (
            "$this->expectException(EmptyOrder::class);",
            "$this->expectExceptionObject(new EmptyOrder());",
            "yield 'empty' => [new EmptyOrder()];",
            "} catch (EmptyOrder $refusal) {",
        ):
            self.assertEqual([], self.proven(unit), unit)

    def test_an_import_does_not_prove_a_refusal(self):
        problems = self.proven("use App\\Order\\Domain\\Exception\\EmptyOrder;\n")

        self.assertEqual(["src/Order/Domain/Exception/EmptyOrder.php"], [path for path, _, _ in problems])

    def test_an_unproven_refusal_is_allowed_with_a_reason_and_the_test_naming_it(self):
        entry = {"EmptyOrder": {"reason": "thrown by a handler", "test": "tests/Functional/OrderTest.php"}}

        self.assertEqual([], self.proven("", entry, "$this->expectException(EmptyOrder::class);"))
        self.assertEqual(1, len(self.proven("", entry, "")))
        self.assertEqual(1, len(self.proven("new EmptyOrder()", entry, "new EmptyOrder()")))

    def test_an_abstract_refusal_is_never_expected(self):
        precise = [("tests/Unit/OrderTest.php", "$this->expectException(EmptyOrder::class);"), ("tests/Support/DomainExceptions.php", "catch (InvalidOrder $e)")]
        vague = "$this->expectException(InvalidOrder::class);\ncatch (\\RuntimeException | InvalidOrder $e) {}\n"

        self.assertEqual([], list(rules_local.rule_precise_refusal("", self.REFUSALS + precise, {})))
        self.assertEqual([1, 2], [line for _, line, _ in rules_local.rule_precise_refusal("", self.REFUSALS + [("tests/Unit/OrderTest.php", vague)], {})])

    UNIT = "tests/Unit/Order/OrderTest.php"
    APPLICATION = "tests/Functional/Order/Application/OrderUseCasesTest.php"
    NOT_FOUND = ("src/Shared/Domain/Exception/NotFound.php", "<?php\nfinal class NotFound extends DomainException\n{\n}\n")

    def run_rule(self, name, files, config=None):
        return list(rules_local.PER_REPO[name](".", self.REFUSALS + [self.NOT_FOUND] + files, config or {}))

    def test_a_refusal_is_asserted_in_one_layer(self):
        unit = (self.UNIT, "new EmptyOrder(); new NotFound();")
        api = ("tests/Functional/Order/Presentation/OrderApiTest.php", "new EmptyOrder();")
        both = [unit, (self.APPLICATION, "$this->expectException(EmptyOrder::class); new NotFound();")]
        entry = {"layeredRefusals": {"EmptyOrder": "the handler saves nothing"}}

        self.assertEqual([], self.run_rule("layered-refusal", [unit, api]))
        self.assertEqual([self.APPLICATION], [path for path, _, _ in self.run_rule("layered-refusal", both)])
        self.assertEqual([], self.run_rule("layered-refusal", both, entry))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("layered-refusal", [unit], entry)])

    def test_a_refusal_has_one_owner(self):
        one = (self.UNIT, "new EmptyOrder(); new NotFound();")
        two = [one, ("tests/Unit/Order/BasketTest.php", "EmptyOrder::class; new NotFound();")]

        self.assertEqual([], self.run_rule("refusal-owner", [one]))
        self.assertEqual(1, len(self.run_rule("refusal-owner", two)))
        self.assertEqual([], self.run_rule("refusal-owner", two, {"refusalOwners": {"EmptyOrder": 2}}))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("refusal-owner", [one], {"refusalOwners": {"EmptyOrder": 2}})])

    def test_an_isolation_test_lives_in_the_shared_one(self):
        method = "public function testAnOrderOfAnotherWorkspaceIsHidden(): void {}\n"
        shared = [("tests/Functional/Identity/Application/WorkspaceFiltersTest.php", method)]
        own = [(self.APPLICATION, method)]
        entry = {"isolationTests": {"OrderUseCasesTest::testAnOrderOfAnotherWorkspaceIsHidden": "foreign id given to a creation"}}

        self.assertEqual([], self.run_rule("isolation-test", shared))
        self.assertEqual([(self.APPLICATION, 1)], [(path, line) for path, line, _ in self.run_rule("isolation-test", own)])
        self.assertEqual([], self.run_rule("isolation-test", own, entry))
        self.assertEqual(["rules.json"], [path for path, _, _ in self.run_rule("isolation-test", shared, entry)])

class WorkspaceRulesTest(unittest.TestCase):
    REPOSITORY = "src/Stock/Infrastructure/Persistence/Doctrine/DoctrineStockRepository.php"
    ROWS = "tests/Functional/Identity/Application/WorkspaceFiltersTest.php"
    CLASS = "class DoctrineStockRepository\n{\n    public function __construct(private WorkspaceScope $scope) {}\n\n    public function add(StockItem $item): void {}\n\n    public function all(array $ids = []): array {}\n}\n"
    ENTITY = ("src/Order/Domain/Order.php", "#[ORM\\Table(name: '`order`')]\nclass Order\n{\n    private Workspace $workspace;\n}\n")
    LINES = ("src/Order/Domain/OrderLine.php", "#[ORM\\Table(name: 'order_line')]\nclass OrderLine\n{\n    private Order $order;\n}\n")
    ADAPTER = "src/Order/Infrastructure/Persistence/Doctrine/DoctrineOrders.php"

    def readers(self, rows, config=None, source=None):
        files = [(self.REPOSITORY, source or self.CLASS), (self.ROWS, rows)]
        return list(rules_local.PER_REPO["workspace-reader-rows"](".", files, config or {}))

    def statements(self, body, config=None):
        files = [self.ENTITY, self.LINES, (self.ADAPTER, "<?php\n" + body)]
        return list(rules_local.PER_REPO["workspace-sql"](".", files, config or {}))

    def test_a_reader_under_a_workspace_needs_a_row(self):
        row = "        yield 'DoctrineStockRepository::all' => ['sql', $read];\n"
        self.assertEqual([], self.readers(row))
        self.assertEqual([], self.readers(row.replace("::all'", "::all, by product'")))
        self.assertEqual([(self.REPOSITORY, 7)], [(path, number) for path, number, _ in self.readers("")])
        self.assertEqual(1, len(self.readers(row.replace("::all'", "::allOfThem'"))))
        self.assertEqual([], self.readers("", source=self.CLASS.replace("WorkspaceScope $scope", "Connection $connection")))

    def test_a_reader_without_a_row_needs_an_allow_entry_that_still_applies(self):
        config = {"workspaceReaders": {"DoctrineStockRepository::all": "reads nothing"}}
        self.assertEqual([], self.readers("", config))
        self.assertEqual(1, len(self.readers("        yield 'DoctrineStockRepository::all' => [];\n", config)))

    def test_raw_sql_on_a_workspace_table_filters_on_the_workspace(self):
        heredoc = "$sql = <<<'SQL'\n    SELECT o.id\n    FROM \"order\" o\n    %s\n    SQL;\n"
        self.assertEqual([], self.statements(heredoc % "WHERE o.workspace_id = :workspace"))
        self.assertEqual([(self.ADAPTER, 2)], [(path, number) for path, number, _ in self.statements(heredoc % "WHERE o.id = :id")])
        for unfiltered in ("'SELECT id FROM \"order\"'", '"SELECT id FROM \\"order\\""', "'SELECT 1 FROM order_line l JOIN \"order\" o ON o.id = l.order_id'", "'UPDATE \"order\" SET note = :note'", "'DELETE FROM \"order\"'", "'UPDATE %s SET variant = :to'", '"SELECT id FROM {$table}"'):
            self.assertEqual(1, len(self.statements("$sql = %s;\n" % unfiltered)), unfiltered)
        for harmless in ("'SELECT id FROM order_line'", "'SELECT 1'", "'EXISTS (SELECT 1 FROM '.Order::class.' o)'", "'o.id = :id'"):
            self.assertEqual([], self.statements("$sql = %s;\n" % harmless), harmless)

    def test_an_unfiltered_statement_allow_needs_a_hit(self):
        config = {"workspaceSql": {self.ADAPTER: "ids already scoped"}}
        self.assertEqual([], self.statements("$sql = 'SELECT id FROM \"order\"';\n", config))
        self.assertEqual(1, len(self.statements("$sql = 'SELECT 1';\n", config)))


class DeployEnvRuleTest(unittest.TestCase):
    ENTRYPOINT = "docker/php/docker-entrypoint.sh"

    def problems(self, config=None, dist="", config_files=None, sources=None, required=""):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for path, text in {
                "deploy/.env.dist": dist,
                self.ENTRYPOINT: 'REQUIRED_ENV="%s"\n' % required,
                **(config_files or {}),
            }.items():
                (root / path).parent.mkdir(parents=True, exist_ok=True)
                (root / path).write_text(text, encoding="utf-8")
            files = list((sources or {}).items())
            return list(rules_local.PER_REPO["deploy-env"](str(root), files, config or {}))

    def read(self, expression):
        return {"config/packages/x.yaml": "x: '%%env(%s)%%'\n" % expression}

    def test_a_config_read_must_be_deployed_or_listed(self):
        files = self.read("NEW_VAR")
        missing = self.problems(config_files=files)
        self.assertEqual(1, len(missing))
        self.assertEqual(("config/packages/x.yaml", 1), missing[0][:2])
        self.assertIn("NEW_VAR", missing[0][2])
        self.assertEqual([], self.problems(config_files=files, dist="NEW_VAR=\n", required="NEW_VAR"))
        self.assertEqual([], self.problems({"envOutsideDeploy": {"NEW_VAR": "dev only"}}, config_files=files))

    def test_an_env_read_by_src_or_by_the_sign_in_bundle_is_read_too(self):
        source = {"src/A/B.php": "<?php\n#[Autowire(env: 'NEW_VAR')]\n"}
        self.assertEqual([("src/A/B.php", 2)], [problem[:2] for problem in self.problems(sources=source)])
        self.assertEqual([], self.problems(sources=source, dist="NEW_VAR=x\n", required="NEW_VAR"))
        bundle = {"composer.json": '{"require": {\n"mossyleaf-studio/sign-in-bundle": "^1.0"}}\n'}
        self.assertEqual([("composer.json", 2)] * 6, [problem[:2] for problem in self.problems(config_files=bundle)])

    def test_optional_reads_are_skipped_and_resolve_is_unwrapped(self):
        for expression in ("default::X", "bool:default::X", "default:param:X"):
            self.assertEqual([], self.problems(config_files=self.read(expression)), expression)
        problems = self.problems(config_files=self.read("resolve:X"))
        self.assertEqual(1, len(problems))
        self.assertIn("X ", problems[0][2])

    def test_a_listed_name_nothing_reads_is_reported(self):
        problems = self.problems({"envOutsideDeploy": {"GONE": "old"}})
        self.assertEqual([("rules.json", 1)], [problem[:2] for problem in problems])
        self.assertIn("GONE", problems[0][2])
        self.assertEqual([], self.problems({"envOutsideDeploy": {"X": "dev"}}, config_files=self.read("default::X")))

    def test_the_entrypoint_names_every_required_deployed_var(self):
        files = self.read("NEW_VAR")
        problems = self.problems(config_files=files, dist="NEW_VAR=\n", required="OTHER")
        self.assertEqual([(self.ENTRYPOINT, 1)], [problem[:2] for problem in problems])
        self.assertIn("NEW_VAR", problems[0][2])
        self.assertEqual([], self.problems(config_files=files, dist="NEW_VAR=\n", required="OTHER NEW_VAR"))

    def run_entrypoint(self, **variables):
        return subprocess.run(
            ["sh", self.ENTRYPOINT, "frankenphp"],
            env={"PATH": os.environ["PATH"], **variables},
            capture_output=True, text=True, cwd=Path(__file__).parents[1],
        )

    def test_the_entrypoint_refuses_to_start_without_a_required_var(self):
        result = self.run_entrypoint(APP_SECRET="", APP_ENCRYPTION_KEY="k", DEFAULT_URI="https://x")
        self.assertEqual(1, result.returncode)
        self.assertIn("APP_SECRET is empty", result.stderr)
        self.assertIn("OIDC_CLIENT_SECRET is empty", result.stderr)
        self.assertNotIn("Waiting for the database", result.stdout + result.stderr)



if __name__ == "__main__":
    unittest.main()

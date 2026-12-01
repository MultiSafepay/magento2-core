<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is provided with Magento in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * Copyright © 2026 MultiSafepay, Inc. All rights reserved.
 * See DISCLAIMER.md for disclaimer details.
 */

declare(strict_types=1);

namespace MultiSafepay\ConnectCore\Test\Integration\Service\Process;

use Exception;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Payment\Transaction\CollectionFactory as TransactionCollectionFactory;
use MultiSafepay\ConnectCore\Service\Process\CreateInvoice;
use MultiSafepay\ConnectCore\Service\Transaction\StatusOperation\StatusOperationInterface;
use MultiSafepay\ConnectCore\Test\Integration\AbstractTestCase;

class CreateInvoiceTest extends AbstractTestCase
{
    /**
     * @var CreateInvoice
     */
    private $createInvoice;

    /**
     * @var OrderRepositoryInterface
     */
    private $orderRepository;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->createInvoice = $this->getObjectManager()->create(CreateInvoice::class);
        $this->orderRepository = $this->getObjectManager()->create(OrderRepositoryInterface::class);
    }

    /**
     * Tests that the capture transaction is not written before the order is saved, and that saving the order
     * stores exactly one closed capture transaction together with the invoice
     *
     * @magentoDataFixture   Magento/Sales/_files/order.php
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     *
     * @return void
     * @throws Exception
     */
    public function testCaptureTransactionIsOnlySavedTogetherWithTheOrder(): void
    {
        $order = $this->getOrderWithVisaPaymentMethod();
        $transactionData = $this->getTransactionData();
        $pspId = (string)$transactionData['transaction_id'];

        $response = $this->createInvoice->execute($order, $transactionData);

        self::assertSame([StatusOperationInterface::SUCCESS_PARAMETER => true], $response);
        self::assertCount(0, $this->getPaymentTransactions($order, $pspId));
        self::assertSame(0, $this->countInvoices($order));

        $this->orderRepository->save($order);

        $transactions = $this->getPaymentTransactions($order, $pspId);
        self::assertCount(1, $transactions);

        /** @var Transaction $paymentTransaction */
        $paymentTransaction = reset($transactions);
        self::assertSame(TransactionInterface::TYPE_CAPTURE, $paymentTransaction->getTxnType());
        self::assertSame(1, (int)$paymentTransaction->getIsClosed());
        self::assertSame($pspId, $paymentTransaction->getParentTxnId());
        self::assertSame(1, $this->countInvoices($order));
    }

    /**
     * Tests that when the order of a first attempt is never saved, for example because the order save failed,
     * a retry with a freshly loaded order creates exactly one transaction and one invoice
     *
     * @magentoDataFixture   Magento/Sales/_files/order.php
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     *
     * @return void
     * @throws Exception
     */
    public function testRetryAfterUnsavedAttemptCreatesSingleTransactionAndInvoice(): void
    {
        $order = $this->getOrderWithVisaPaymentMethod();
        $orderId = (int)$order->getId();
        $transactionData = $this->getTransactionData();
        $pspId = (string)$transactionData['transaction_id'];

        $this->createInvoice->execute($order, $transactionData);
        self::assertCount(0, $this->getPaymentTransactions($order, $pspId));

        /** @var Order $retryOrder */
        $retryOrder = $this->getObjectManager()->create(Order::class)->load($orderId);
        $response = $this->createInvoice->execute($retryOrder, $transactionData);
        self::assertSame([StatusOperationInterface::SUCCESS_PARAMETER => true], $response);

        $this->orderRepository->save($retryOrder);

        self::assertCount(1, $this->getPaymentTransactions($retryOrder, $pspId));
        self::assertSame(1, $this->countInvoices($retryOrder));
    }

    /**
     * Tests that for a manual capture transaction the authorization transaction is not written before the order
     * is saved, and that saving the order stores exactly one open authorization transaction without an invoice
     *
     * @magentoDataFixture   Magento/Sales/_files/order.php
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     *
     * @return void
     * @throws Exception
     */
    public function testManualCaptureAuthorizationTransactionIsOnlySavedTogetherWithTheOrder(): void
    {
        $order = $this->getOrderWithVisaPaymentMethod();
        $transactionData = $this->getManualCaptureTransactionData();
        $pspId = (string)$transactionData['transaction_id'];

        $response = $this->createInvoice->execute($order, $transactionData);

        self::assertSame([StatusOperationInterface::SUCCESS_PARAMETER => true], $response);
        self::assertCount(0, $this->getPaymentTransactions($order, $pspId));

        $this->orderRepository->save($order);

        $transactions = $this->getPaymentTransactions($order, $pspId);
        self::assertCount(1, $transactions);

        /** @var Transaction $paymentTransaction */
        $paymentTransaction = reset($transactions);
        self::assertSame(TransactionInterface::TYPE_AUTH, $paymentTransaction->getTxnType());
        self::assertSame(0, (int)$paymentTransaction->getIsClosed());
        self::assertSame(0, $this->countInvoices($order));
    }

    /**
     * Retrieves the payment transactions with the given PSP ID that are stored in the database for the order
     *
     * @param Order $order
     * @param string $pspId
     * @return Transaction[]
     */
    private function getPaymentTransactions(Order $order, string $pspId): array
    {
        $collection = $this->getObjectManager()->get(TransactionCollectionFactory::class)->create();
        $collection->addOrderIdFilter((int)$order->getId());
        $collection->addFieldToFilter('txn_id', $pspId);

        return $collection->getItems();
    }

    /**
     * Counts the invoices that are stored in the database for the order
     *
     * @param Order $order
     * @return int
     */
    private function countInvoices(Order $order): int
    {
        $collection = $this->getObjectManager()->get(InvoiceCollectionFactory::class)->create();
        $collection->addFieldToFilter('order_id', (int)$order->getId());

        return $collection->getSize();
    }
}

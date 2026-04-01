<?php

declare(strict_types=1);

namespace Tests\Unit\FlowLogos;

use App\Services\FlowLogos\FlowLogosService;
use Tests\TestCase;

final class FlowLogosServiceTest extends TestCase
{
    public function test_it_detects_seeded_intent(): void
    {
        config()->set('flowlogos.intent_keywords', [
            'issue_invoice' => ['issue invoice', 'create invoice'],
        ]);

        $service = new FlowLogosService;
        $parsed = $service->parse('Please issue invoice Q-3321');

        $this->assertSame('issue_invoice', $parsed['intent']);
        $this->assertGreaterThanOrEqual(35, $parsed['score']);
    }

    public function test_it_extracts_unknown_words(): void
    {
        config()->set('flowlogos.intent_keywords', [
            'mark_paid' => ['mark paid'],
        ]);

        $service = new FlowLogosService;
        $parsed = $service->parse('mark paid ramesh tomorrow');

        $this->assertContains('ramesh', $parsed['unknown_words']);
        $this->assertContains('tomorrow', $parsed['unknown_words']);
    }

    public function test_parse_flow_chat_command_lists_orders(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('please show orders');

        $this->assertSame('GET_ORDERS', $cmd['intent']);
        $this->assertSame('order', $cmd['entity']);
        $this->assertGreaterThanOrEqual(0.7, $cmd['confidence']);
    }

    public function test_parse_flow_chat_command_lists_invoices(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('please list invoices');

        $this->assertSame('GET_INVOICES', $cmd['intent']);
        $this->assertSame('invoice', $cmd['entity']);
        $this->assertGreaterThanOrEqual(0.7, $cmd['confidence']);
    }

    public function test_parse_flow_chat_command_updates_status(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('Mark order #42 as completed');

        $this->assertSame('UPDATE_STATUS', $cmd['intent']);
        $this->assertSame(42, $cmd['entity_id']);
        $this->assertSame('Completed', $cmd['payload']['status']);
        $this->assertGreaterThanOrEqual(0.7, $cmd['confidence']);
    }

    public function test_parse_flow_chat_command_create_customer(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('Add customer Ravi 9876543210');

        $this->assertSame('CREATE_CUSTOMER', $cmd['intent']);
        $this->assertSame('customer', $cmd['entity']);
        $this->assertSame('Ravi', $cmd['payload']['name']);
        $this->assertSame('9876543210', $cmd['payload']['phone']);
    }

    public function test_parse_flow_chat_command_create_customer_preserves_trailing_digit_in_name(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('Add customer FlowOSSmoke8355c9 9102128655');

        $this->assertSame('CREATE_CUSTOMER', $cmd['intent']);
        $this->assertSame('FlowOSSmoke8355c9', $cmd['payload']['name']);
        $this->assertSame('9102128655', $cmd['payload']['phone']);
    }

    public function test_parse_flow_chat_command_create_job_for_name(): void
    {
        $service = new FlowLogosService;
        $cmd = $service->parseFlowChatCommand('Create job for Ravi visiting card');

        $this->assertSame('CREATE_JOB', $cmd['intent']);
        $this->assertSame('job', $cmd['entity']);
        $this->assertSame('Ravi', $cmd['payload']['customer_name']);
        $this->assertSame('visiting card', $cmd['payload']['job_type']);
    }
}

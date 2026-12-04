"""Render the private first-link interaction traced in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'First checkout link | Existing internal implementation\nDotted arrows: runtime calls or data',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.35', 'ranksep': '0.45'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.8', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    with Cluster('Application · no HTTP, Console or MCP entry to these commands'):
        bus = Node('Configured CommandBus', nodeid='bus')
        prepare = Node('PrepareCheckoutLinkHandler', nodeid='prepare')
        link = Node('LinkCheckoutHandler', nodeid='link')
        inspect = Node('InspectCheckoutLink · injected CheckoutObserver\nInstalled observer cannot submit write evidence', nodeid='inspect')
        finalize = Node('FinalizeCheckoutLinkHandler', nodeid='finalize')
        status = Node('GetCheckoutLinkResultHandler · QueryBus', nodeid='status')
        events = Node('CheckoutLinked · WorktreeLinked', nodeid='events')
    writer = Node('CheckoutLinkWriterBoundary\nProduction refuses; tests inject readback under simulated exclusion', nodeid='writer')
    with Cluster('Persistence · shared PostgreSQL connection'):
        journal = Node('PostgresCheckoutLinkJournal', nodeid='journal')
        proposal = Node('Private proposal\nExact evidence; ten-minute expiry', nodeid='proposal')
        intent = Node('Pending intent · path and ID reservations · audit\nNo marker publication or linked result', nodeid='intent')
        linked = Node('Linked Checkout + selected Worktree\nOriginal result + audit + first locator history', nodeid='linked')
    bus >> Edge(label='1. Prepare') >> prepare
    bus >> Edge(label='2. Confirm separately') >> link
    prepare >> Edge(label='1a. Observe before transaction') >> inspect
    link >> Edge(label='2a. Re-observe unless already pending') >> inspect
    prepare >> Edge(label='1b. Fence and prepare') >> journal
    link >> Edge(label='2b. Fence, compare and admit') >> journal
    journal >> Edge(label='1c. Store proposal') >> proposal
    journal >> Edge(label='2c. Write together') >> intent
    bus >> Edge(label='3. Finalize exact pending operation') >> finalize
    finalize >> Edge(label='3a. Require admitted marker readback under Host lock') >> writer
    finalize >> Edge(label='3b. Recheck fence; commit together') >> linked
    finalize >> Edge(label='3c. Emit only after commit') >> events
    status >> Edge(label='4. Read committed result without reopening Git') >> journal

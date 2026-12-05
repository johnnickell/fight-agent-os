"""Render the installed confirmation path and its explicit physical hold."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'First checkout link | Dotted arrows: calls or data',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.35', 'ranksep': '0.45'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.8', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    native = Node('Mac observation client\nPinned primary checkout and config', nodeid='native')
    with Cluster('Installed entries'):
        console = Node('Protected Console\nSigned native observation', nodeid='console')
        http = Node('Authenticated HTTPS\nOriginal human reads and confirms', nodeid='http')
    with Cluster('Application'):
        prepare = Node('PrepareCheckoutLinkHandler\nBind exact evidence and expiry', nodeid='prepare')
        consent = Node('Confirmation query and command\nRecheck registration and fingerprint', nodeid='consent')
        held = Node('Publish remains held\nNo reservation, Git write or link', nodeid='held')
    journal = Node('PostgreSQL proposal journal\nPrivate evidence and human consent', nodeid='journal')
    native >> Edge(label='Challenge-bound facts') >> console
    console >> Edge(label='Observe') >> prepare
    http >> Edge(label='Retrieve or confirm') >> consent
    prepare >> Edge(label='Retain') >> journal
    consent >> Edge(label='Read or record consent') >> journal
    journal >> Edge(label='Check consent on signed publish') >> held

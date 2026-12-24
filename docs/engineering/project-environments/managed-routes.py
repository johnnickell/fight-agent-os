"""Trace managed HTTPS routes; the adjacent README pins the source revision."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Managed HTTPS routes | Existing implementation\nDotted arrows show control steps (1–4) or request flow (A–C)',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false',
               'labelloc': 'c', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    compose = Node('ProjectCompose::start\nExact checkout, Compose project and binding', nodeid='compose')
    select = Node('IngressPreview::routes\nApps match by slug; tools need endpoint and grant', nodeid='select')
    withdraw = Node('IngressPreview::withdraw\nRemove obsolete pairs before starting services', nodeid='withdraw')
    deploy = Node('IngressPreview::start / deploy\nOffer one gateway and private relay per route', nodeid='deploy')
    supplier = Node('Supplier · routes.tmpl\nAdmit the exact host, binding and route offer', nodeid='supplier')
    gateway = Node('Selected Compose project\nfight-https-preview{suffix}', nodeid='gateway')
    relay = Node('Selected Compose project\nfight-preview-relay{suffix}', nodeid='relay')
    backend = Node('Declared backend\nSelected service on its private network', nodeid='backend')

    compose >> Edge(label='1. Match declarations') >> select
    select >> Edge(label='2. Compare saved overlays') >> withdraw
    withdraw >> Edge(label='3. After service readiness') >> deploy
    deploy >> Edge(label='4. Match the offer with registry data') >> supplier
    supplier >> Edge(label='A. Forward the admitted host') >> gateway
    gateway >> Edge(label='B. Forward over the route socket') >> relay
    relay >> Edge(label='C. Use the fixed private endpoint') >> backend

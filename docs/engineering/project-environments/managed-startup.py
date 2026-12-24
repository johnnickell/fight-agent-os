"""Trace managed consumer startup; the adjacent README pins the implementation."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Managed project startup | Existing implementation\nDotted arrows show ordered calls',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.5', 'margin': '0.15,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    select = Node('Agent OS · ProjectEnvironment::run\nSelect exact checkout and Compose project', nodeid='select')
    lookup = Node('Agent OS · ProjectRetirement::lookup\nResolve existing primary and named hosts', nodeid='lookup')
    prepare = Node('Consumer · startup\nPrepare files and optionally run Compose config\nCompose reads any new checkout .env', nodeid='prepare')
    compose = Node('Agent OS · ProjectCompose::run/start\nRecheck binding and selected files\nCompose reads .env and starts healthy services', nodeid='compose')
    ready = Node('Consumer · readiness\nCheck or initialize running services', nodeid='ready')
    ingress = Node('Agent OS · IngressPreview::start\nRecheck, activate and verify the exact routes', nodeid='ingress')
    result = Node('Agent OS · ProjectEnvironment::run\nReport subject, completed steps and URLs', nodeid='result')

    select >> Edge(label='1. If profile declares HTTPS') >> lookup
    lookup >> Edge(label='2. Supply declared inputs') >> prepare
    select >> Edge(label='2. Without HTTPS') >> prepare
    prepare >> Edge(label='3. Use same project and files') >> compose
    compose >> Edge(label='4. Compose up --wait completed') >> ready
    ready >> Edge(label='5. With a binding') >> ingress
    ingress >> Edge(label='6. Return verified URLs') >> result
    ready >> Edge(label='5. Without a binding: no URLs') >> result

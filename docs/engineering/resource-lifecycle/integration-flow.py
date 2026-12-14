"""Render the local integration handoff from Git to API maintenance to readiness."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Local integration | Existing implementation\nDotted arrows: ordered runtime steps',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.55', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'height': '0.45',
               'labelloc': 'c', 'margin': '0.14,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    with Cluster('Host · selected checkout'):
        git = Node('1. bin/integrate → LocalIntegration::run\nAdmit and update Git; check the host runtime revision', nodeid='git')
        startup = Node('2. Startup::up\nProbe Composer in read-only web tooling; repair if needed\nPrepare client assets; start selected services and API', nodeid='startup')
    with Cluster('Selected https_php · running API container'):
        api = Node('3. PHP CLI → integrateDatabase\nCheck script and database identity; apply pending migrations', nodeid='api')
    with Cluster('Host · startup completion'):
        ready = Node('4. Startup::up → Ingress\nStart gateway as needed; probe before printing URLs', nodeid='ready')
        failed = Node('Stop without printing ready URLs', nodeid='failed')

    git >> Edge(label='Git and host runtime accepted') >> startup
    git >> Edge(label='Git failed or host runtime changed') >> failed
    startup >> Edge(label='Preparation failed') >> failed
    startup >> Edge(label='Check mounts; recreate only stale API\nThen Compose exec with expected hash') >> api
    api >> Edge(label='Maintenance succeeded') >> ready
    api >> Edge(label='Failure: attempt API stop') >> failed
    ready >> Edge(label='Probe failed') >> failed

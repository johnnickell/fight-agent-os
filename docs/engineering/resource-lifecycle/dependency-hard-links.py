"""Render the one-root hard-link decision and native removal boundary."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Hard links in dependency retirement | Existing implementation\nDotted arrows: ordered host runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.6', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    require = Node('1. Agent OS: DependencyRetirement::retire\nRequire API 1 and dependency-hard-links', nodeid='require')
    inventory = Node('2. Agent OS: DependencyRetirement::inventory\nWalk one eligible root without following links', nodeid='inventory')
    decision = Node('3. Installed or bundled provider (API 1)\nProvider::requireConfinedHardLinks\nAccount for every name in that root', nodeid='decision')
    final = Node('4. Agent OS: DependencyRetirement::retire\nRecheck consumers and source, repeat 2–3 for this root\nCompare inventories and recheck protections and locator', nodeid='final')
    remove = Node('5. Agent OS: DependencyRetirement::removeRoot\nRemove only the exact root on its filesystem\nVerify the root is absent', nodeid='remove')
    hold = Node('Stop removal\nKeep remaining source and recovery state', nodeid='hold')

    require >> Edge(label='Compatible provider') >> inventory
    require >> Edge(label='Capability missing') >> hold
    inventory >> Edge(label='Regular-file names and stat data') >> decision
    decision >> Edge(label='All roots pass initial checks') >> final
    decision >> Edge(label='Unaccounted or inconsistent links') >> hold
    final >> Edge(label='Any recheck fails') >> hold
    final >> Edge(label='Rechecks pass') >> remove

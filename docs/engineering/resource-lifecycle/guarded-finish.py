"""Render the guarded finish and retry flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Guarded finish and retry | Existing implementation\nDotted arrows: ordered host runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.65', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    admit = Node('Installation::resolve\nPin validated locator bytes and runtime directory', nodeid='admit')
    absent = Node('Teardown::requireAbsent\nProve native absence; do not sweep by name', nodeid='absent')
    down = Node('Teardown::down\nCreate first locator only for a registered checkout\nRecheck identity and remove owned Docker resources', nodeid='down')
    consumers = Node('SourceProtection::checkBindConsumers\nCheck physical path overlap and parent readers\nA running missing bind needs trusted live-root evidence', nodeid='consumers')
    finish = Node('WorktreeRemoval::remove\nRecheck source, runtime identity and native absence\nRecord finish proof and invoke Worktrunk', nodeid='finish')
    complete = Node('WorktreeRemoval closeout\nRecheck Git, Docker, identity and consumers\nRetire saved state only after these checks pass', nodeid='complete')
    hold = Node('Hold remaining effects\nRetain source or recovery state; report why', nodeid='hold')

    admit >> Edge(label='1a. No locator or Git registration') >> absent
    admit >> Edge(label='1b. Registered or validated locator') >> down
    absent >> Edge(label='Surviving resources or uncertain inventory') >> hold
    down >> Edge(label='Failed down or changed identity') >> hold
    down >> Edge(label='2. Docker absent; check source and runtime consumers') >> consumers
    consumers >> Edge(label='Overlap or unavailable live view') >> hold
    consumers >> Edge(label='3. Consumers and independent source guards qualify') >> finish
    finish >> Edge(label='4. Native source and ref outcome verified') >> complete
